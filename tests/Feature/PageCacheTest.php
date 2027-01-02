<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\SummarizedText;
use App\Models\User;
use App\Support\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الصفحات العامة المخزنة: من يأخذها، ورمز CSRF لكل زائر، والإبطال عند تغيّر المحتوى */
class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('books');
        Cache::flush();
        $this->dir = sys_get_temp_dir() . '/page-cache-test-' . uniqid();
        config(['cache.pages.enabled' => true, 'cache.pages.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function book(): Book
    {
        $book = Book::create(['book_identify' => 'cached', 'slug' => 'cached', 'book_language' => 'Arabic',
            'rights_status' => 'public_domain', 'is_published' => true]);
        Storage::disk('books')->put('extracted_texts/cached/0001_فصل.txt', str_repeat('نص الفصل. ', 40));
        SummarizedText::create(['book_id' => $book->id, 'original_file' => '0001_فصل.txt', 'title' => 'العنوان الأول',
            'summarized_text' => 'ملخص الفصل.', 'target_language' => 'Arabic']);
        BookInfo::create(['book_id' => $book->id, 'title' => 'كتاب مخزن', 'author' => 'مؤلف', 'language' => 'Arabic']);

        return $book;
    }

    public function test_guest_gets_the_stored_page_with_their_own_csrf_token(): void
    {
        $this->book();

        // صفحة الكتاب: فيها رمز CSRF (التقييم بالنجوم)
        $first = $this->get('/books/cached/arabic')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
        $firstToken = session()->token();
        $this->assertStringContainsString($firstToken, $first->getContent());

        $this->flushSession();
        $this->startSession();
        $second = $this->get('/books/cached/arabic')->assertOk()->assertHeader('X-Page-Cache', 'HIT');
        $token = session()->token();
        $this->assertNotSame($firstToken, $token);
        $this->assertStringContainsString($token, $second->getContent());
        $this->assertStringNotContainsString($firstToken, $second->getContent());
        $this->assertStringNotContainsString(PageCache::TOKEN, $second->getContent());
        $second->assertSee('كتاب مخزن');
    }

    public function test_content_change_invalidates_the_book_pages(): void
    {
        $book = $this->book();
        $this->get('/books/cached/arabic/summary')->assertHeader('X-Page-Cache', 'MISS');
        $this->get('/books/cached/arabic/summary')->assertHeader('X-Page-Cache', 'HIT');

        SummarizedText::where('book_id', $book->id)->first()->update(['summarized_text' => 'ملخص معدّل.']);

        $this->get('/books/cached/arabic/summary')->assertHeader('X-Page-Cache', 'MISS');
    }

    public function test_signed_in_users_rated_visitors_and_unknown_queries_are_not_cached(): void
    {
        $this->book();

        $this->actingAs(User::factory()->create())
            ->get('/books/cached/arabic/summary')->assertOk()->assertHeaderMissing('X-Page-Cache');
        auth()->logout();

        $this->get('/books/cached/arabic/summary?utm_source=x')->assertOk()->assertHeaderMissing('X-Page-Cache');

        $this->withCookie('nb_device', str_repeat('a', 40))
            ->get('/books/cached/arabic/summary')->assertOk()->assertHeaderMissing('X-Page-Cache');
    }

    /** @return string الصفحة كما يراها زائر، دون رمز CSRF المتغير ومعرّفات الشعار العشوائية */
    private function visit(string $uri, string $language, string $cache): string
    {
        $this->flushSession();
        $html = $this->get($uri, ['Accept-Language' => $language])->assertOk()->assertHeader('X-Page-Cache', $cache)->getContent();

        // ووقت فتح النموذج المشفّر (SpamGuard)
        return preg_replace(['/nibras[0-9a-f]{6}/', '/(name="_started" value=")[^"]*/'], ['nibras', '$1'], str_replace(csrf_token(), 'CSRF', $html));
    }

    public function test_warm_prepares_every_home_page_exactly_as_a_visitor_gets_it(): void
    {
        $this->book();
        $pages = [['/', 'ar'], ['/', 'en'], ['/?lang=ar', 'ar'], ['/?lang=en', 'en']];
        $built = array_map(fn ($p) => $this->visit($p[0], $p[1], 'MISS'), $pages);

        PageCache::flush();
        $this->artisan('page-cache:warm')->assertSuccessful();

        foreach ($pages as $i => [$uri, $language]) {
            $warmed = $this->visit($uri, $language, 'HIT');
            $this->assertSame($built[$i], $warmed, "{$uri} [{$language}]");
            $this->assertStringContainsString("<html lang=\"{$language}\"", $warmed);
        }
    }

    public function test_warm_renews_old_copies_before_they_expire_and_leaves_fresh_ones(): void
    {
        $this->artisan('page-cache:warm')->assertSuccessful();
        $files = glob($this->dir . '/*/*.gz');
        $this->assertCount(4, $files);

        $age = function (int $seconds) use ($files) {
            foreach ($files as $file) {
                touch($file, time() - $seconds);
            }
            clearstatcache();
        };
        $oldest = function () use ($files) {
            clearstatcache();

            return time() - min(array_map('filemtime', $files));
        };

        $age(600);
        $this->artisan('page-cache:warm')->assertSuccessful();
        $this->assertGreaterThanOrEqual(600, $oldest());

        // ما زالت صالحة للزوار (أقل من 30 دقيقة) لكنها قاربت الانتهاء
        $age(1500);
        $this->visit('/', 'ar', 'HIT');
        $this->artisan('page-cache:warm')->assertSuccessful();
        $this->assertLessThan(120, $oldest());
    }

    public function test_visitors_cannot_force_a_rebuild(): void
    {
        $this->visit('/', 'ar', 'MISS');
        $this->flushSession();
        $this->get('/', ['Accept-Language' => 'ar', PageCache::MAX_AGE => '0', 'X-Page-Cache-Max-Age' => '0'])
            ->assertHeader('X-Page-Cache', 'HIT');
    }
}
