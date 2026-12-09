<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\SummarizedText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ما يراه القارئ: أرقام الرئيسية، والفهرس المختصر في صفحة الكتاب، وغياب إشارة الذكاء الاصطناعي */
class SiteReaderPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('books');
        Cache::flush();
        app()->setLocale('ar');
    }

    private function book(string $id, bool $published, int $chapters): Book
    {
        $book = Book::create(['book_identify' => $id, 'slug' => $id, 'book_language' => 'Arabic',
            'rights_status' => 'public_domain', 'is_published' => $published]);
        for ($i = 1; $i <= $chapters; $i++) {
            $file = sprintf('%04d_فصل_%d.txt', $i, $i);
            Storage::disk('books')->put("extracted_texts/{$id}/{$file}", str_repeat("نص الفصل {$i}. ", 40));
            SummarizedText::create(['book_id' => $book->id, 'original_file' => $file, 'title' => "عنوان الفصل {$i}",
                'summarized_text' => "ملخص الفصل {$i}.", 'target_language' => 'Arabic']);
        }
        BookInfo::create(['book_id' => $book->id, 'title' => "كتاب {$id}", 'author' => 'مؤلف', 'language' => 'Arabic']);

        return $book;
    }

    public function test_home_counts_all_published_books_and_their_chapters(): void
    {
        foreach (range(1, 9) as $n) {
            $this->book("pub{$n}", true, 2); // أكثر من الثمانية المعروضة
        }
        $this->book('hidden', false, 5);

        $page = $this->get('/?lang=ar')->assertOk();

        $page->assertSeeInOrder(['9', __('Published books')]);
        $page->assertSeeInOrder(['18', __('Chapters ready to read')]);
        $page->assertDontSee(__('Processed Files'))->assertDontSee(__('Processing Types'));
    }

    public function test_book_cards_link_to_the_language_page_and_lists_declare_canonical(): void
    {
        $book = $this->book('direct', true, 2);
        // الكتاب يظهر في القوائم حين تكون له معلومات وغلاف
        \App\Models\BookCover::create(['book_id' => Book::where('book_identify', 'direct')->value('id'), 'language' => 'Arabic', 'design' => [], 'path' => 'covers/direct.png', 'source' => 'free']);
        $direct = route('books.site.home', ['direct', 'arabic']);

        // البطاقة تشير إلى صفحة اللغة مباشرة لا إلى /books/direct (تحويل مؤقت لا تفهرسه Google)
        $home = $this->get('/?lang=ar')->assertOk();
        $home->assertSee('href="' . $direct . '"', false)->assertDontSee('href="' . route('books.show', 'direct') . '"', false);
        $home->assertSee('<link rel="canonical" href="' . route('home') . '">', false);

        $this->get('/books?q=x&category=&page=1')->assertOk()
            ->assertSee('<link rel="canonical" href="' . route('books.index') . '">', false);
        $this->get('/books?page=2')->assertOk()
            ->assertSee('<link rel="canonical" href="' . route('books.index', ['page' => 2]) . '">', false);
    }

    public function test_long_contents_show_six_chapters_and_fold_the_rest(): void
    {
        $this->book('longbook', true, 13);

        $page = $this->get(route('books.site.home', ['bookIdentify' => 'longbook', 'lang' => 'arabic']))->assertOk();

        $page->assertSee(__('Show the full contents (:n)', ['n' => 13]));
        $html = $page->getContent();
        // كل الفصول في الصفحة (مطوية، لا محذوفة) بلا مقتطفات
        $this->assertSame(13, substr_count($html, 'class="flex items-stretch"'));
        $this->assertStringContainsString('<details', $html);
        $this->assertStringNotContainsString('line-clamp-2', $html);
    }

    public function test_short_contents_are_shown_in_full(): void
    {
        $this->book('shortbook', true, 4);

        $this->get(route('books.site.home', ['bookIdentify' => 'shortbook', 'lang' => 'arabic']))->assertOk()
            ->assertDontSee(__('Show the full contents (:n)', ['n' => 4]));
    }

    public function test_summary_pages_do_not_mention_ai(): void
    {
        $this->book('aibook', true, 1);

        $this->followingRedirects()->get(route('books.site.summary.item', ['bookIdentify' => 'aibook', 'lang' => 'arabic', 'number' => 1]))->assertOk()
            ->assertDontSee(__('Prepared with the help of AI and may contain errors.'))
            ->assertDontSee('fa-robot', false);
    }

    public function test_chapters_take_thumbs_and_the_book_keeps_stars(): void
    {
        $book = $this->book('rated', true, 2);
        $vote = fn (string $kind, int $stars, ?int $chapter = 1) => $this->postJson(route('ratings.store'),
            ['book' => $book->id, 'kind' => $kind, 'language' => $kind === 'book' ? null : 'Arabic', 'chapter' => $kind === 'book' ? null : $chapter, 'stars' => $stars]);

        $vote('summary', 5)->assertOk()->assertJson(['up' => 1, 'down' => 0, 'mine' => 5]);
        $vote('summary', 3)->assertStatus(422); // لا نجوم للفصل
        $vote('book', 3)->assertOk()->assertJson(['average' => 3.0, 'count' => 1]);

        // الصفحة: إعجاب وعدم إعجاب، لا نجوم
        $this->followingRedirects()->get(route('books.site.summary.item', ['bookIdentify' => 'rated', 'lang' => 'arabic', 'number' => 1]))
            ->assertOk()->assertSee('fa-thumbs-up', false)->assertSee('fa-thumbs-down', false)->assertDontSee('★');
    }

    public function test_book_page_shows_the_original_language_whatever_it_is(): void
    {
        $translated = $this->book('crime', true, 1);
        $translated->update(['original_language' => 'ru']);
        $this->get(route('books.site.home', ['bookIdentify' => 'crime', 'lang' => 'arabic']))->assertOk()
            ->assertSee('الأصل باللغة الروسية');

        // بلا لغة أصلية محددة: لغة النص المرفوع نفسها
        $this->book('native', true, 1);
        $this->get(route('books.site.home', ['bookIdentify' => 'native', 'lang' => 'arabic']))->assertOk()
            ->assertSee('الأصل باللغة العربية');
    }

    public function test_each_volume_page_links_to_the_other_volumes(): void
    {
        $series = \App\Models\BookSeries::create(['title' => 'كتاب في جزأين']);
        $one = $this->book('vol1', true, 1);
        $two = $this->book('vol2', true, 1);
        $hidden = $this->book('vol3', false, 1);
        foreach ([[$one, 1], [$two, 2], [$hidden, 3]] as [$b, $n]) {
            $b->update(['series_id' => $series->id, 'volume_number' => $n]);
        }

        $page = $this->get(route('books.site.home', ['vol2', 'arabic']))->assertOk();
        $page->assertSee(__('This book has :n volumes', ['n' => 2]))
            ->assertSee('href="' . route('books.show', 'vol1') . '"', false)
            ->assertDontSee(route('books.show', 'vol3'), false)
            ->assertSee('aria-current="page">2<', false);

    }
}
