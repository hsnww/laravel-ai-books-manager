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
}
