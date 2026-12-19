<?php

namespace Tests\Feature;

use App\Jobs\DownloadLoveReadBookJob;
use App\Jobs\TranslateSourceBookInfoJob;
use App\Models\Book;
use App\Models\SourceBook;
use App\Services\LoveReadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * جلب كتاب من loveread.ec برقمه: المعلومات، الصفحات، النص بعلامات #####، والكتاب مقسمًا إلى فصوله.
 */
class LoveReadImportTest extends TestCase
{
    use RefreshDatabase;

    private const ID = 1522;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('books');
        config(['services.loveread.delay' => 0]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/loveread/' . self::ID));
        parent::tearDown();
    }

    public function test_parses_book_numbers_and_links(): void
    {
        $this->assertSame([140737, 1522], LoveReadService::parseIds("140737\nhttps://loveread.ec/book-comments.php?book=1522, 140737"));
        $this->assertSame(55, LoveReadService::parseId('https://loveread.ec/read_book.php?id=55&p=3'));
        $this->assertSame([], LoveReadService::parseIds('abc'));
    }

    public function test_reads_book_info_page(): void
    {
        $this->fakeSite();

        $info = app(LoveReadService::class)->fetchInfo(self::ID);

        $this->assertSame('Белая гвардия', $info['title']);
        $this->assertSame(['Михаил Булгаков'], $info['authors']);
        $this->assertSame(['Классическая проза', 'Роман'], $info['genres']);
        $this->assertSame('ООО «Издательство „Эксмо“»', $info['publisher']);
        $this->assertSame(2010, $info['year']);
        $this->assertSame('978-5-699-43407-7', $info['isbn']);
        $this->assertSame(352, $info['print_pages']);
        $this->assertSame('Роман о семье Турбиных.', $info['description']);
        $this->assertSame('https://loveread.ec/img/book_covers/1/1522.webp', $info['cover']);
        // صفحات القراءة من شريط التنقل، لا صفحات الطبعة الورقية
        $this->assertSame(2, $info['pages']);
    }

    public function test_fetches_the_whole_book_and_splits_it_on_chapter_headings(): void
    {
        Queue::fake([TranslateSourceBookInfoJob::class]);
        $this->fakeSite();

        $source = app(LoveReadService::class)->register(self::ID);
        $source->update(['status' => 'queued']);
        (new DownloadLoveReadBookJob($source->id))->handle(app(LoveReadService::class));

        $source->refresh();
        $this->assertSame('imported', $source->status, (string) $source->error);
        $this->assertSame('Белая гвардия', $source->title);
        $this->assertSame(1940, $source->author_death_year);
        $this->assertTrue($source->isPublicDomain());

        $book = $source->book;
        $this->assertSame('ru', $book->book_language);
        $this->assertSame('public_domain', $book->rights_status);
        $this->assertSame(2010, (int) $book->publication_year);
        $this->assertSame('Russian', $book->bookInfos->first()->language);

        $text = Storage::disk('books')->get(Book::sourceTextPath($book->book_identify));
        // العنوان بلا نص تحته يُضم إلى التالي، والفصل الممتد على صفحتين يبقى فصلًا واحدًا
        $this->assertSame(2, substr_count($text, "#####\n"));
        $this->assertStringContainsString("#####\nЧАСТЬ ПЕРВАЯ — 1\n\nВелик был год", $text);
        $this->assertStringContainsString("#####\n2\n\n", $text);
        $this->assertStringContainsString('Продолжение первой главы', $text);
        $this->assertStringNotContainsString('Бесплатная онлайн библиотека', $text);

        $this->assertSame(2, $source->sections);
        $files = Storage::disk('books')->files("extracted_texts/{$book->book_identify}");
        $this->assertCount(2, $files);

        Queue::assertPushed(TranslateSourceBookInfoJob::class);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/loveread/' . self::ID));
    }

    public function test_arabic_info_uses_the_assistant_chosen_when_fetching(): void
    {
        Queue::fake([TranslateSourceBookInfoJob::class]);
        $this->fakeSite();

        $source = app(LoveReadService::class)->register(self::ID);
        \App\Filament\Resources\LoveReadBookResource::queueDownloads(collect([$source]), ['delay' => 0, 'ai_provider' => 'local']);
        // طابور الاختبار متزامن: الجلب يعمل فورًا

        $this->assertSame('imported', $source->refresh()->status, (string) $source->error);
        Queue::assertPushed(TranslateSourceBookInfoJob::class, fn ($job) => $job->provider === 'local' && $job->queue === 'ai-local');

        // زر "إنشاء المعلومات العربية" بمساعد آخر
        TranslateSourceBookInfoJob::dispatchFor($source, 'gemini');
        Queue::assertPushed(TranslateSourceBookInfoJob::class, fn ($job) => $job->provider === 'gemini' && $job->queue === 'ai');
    }

    public function test_unknown_author_stays_protected(): void
    {
        Queue::fake([TranslateSourceBookInfoJob::class]);
        $this->fakeSite(wikidata: false);

        $source = app(LoveReadService::class)->register(self::ID);
        $source->update(['status' => 'queued']);
        (new DownloadLoveReadBookJob($source->id))->handle(app(LoveReadService::class));

        $source->refresh();
        $this->assertSame('imported', $source->status, (string) $source->error);
        $this->assertSame('protected', $source->book->rights_status);
    }

    private function fakeSite(bool $wikidata = true): void
    {
        $long = str_repeat('Велик был год и страшен год по рождестве Христовом 1918. ', 8);
        $nav = '<div class="navigation"><span class="current">1</span><a href="https://loveread.ec/read_book.php?id=1522&p=2">2</a></div>';

        $page1 = <<<HTML
        <html><body><div class="textBook"><div class="floral_divider"><img alt="Бесплатная онлайн библиотека LoveRead.ec"></div>
        <table><tr><td class="read-book-text"><main id="readerContent" class="book-content">
        <a name="gl_2"></a>
        <div class="book-title"><i><b>ЧАСТЬ ПЕРВАЯ</b></i></div>
        <a name="gl_3"></a>
        <div class="book-title"><b>1</b></div>
        <p class=MsoNormal>{$long}</p>
        </main></td></tr></table>{$nav}</div></body></html>
        HTML;

        $page2 = <<<HTML
        <html><body><main id="readerContent">
        <p class="book-paragraph">Продолжение первой главы.</p>
        <div id="chapter-2" class="book-title"><p class="book-title-line">2</p></div>
        <p class="book-paragraph">{$long}</p>
        </main>{$nav}</body></html>
        HTML;

        $info = <<<'HTML'
        <html><body><div class="blockBook">
        <div class="blGenres">Жанр: <a href="genre.php?genre=26">«Классическая проза»</a>, <a href="genre.php?genre=1">«Роман»</a></div>
        <div class="blNameBook"><h2>Белая гвардия</h2></div>
        <div class="blAboutBook">
            <img class="book-cover" src="img/book_covers/1/1522.webp">
            <span>Автор: </span><a href="https://loveread.ec/biography-author.php?author=Bulgakov"><strong>Михаил Булгаков</strong></a><br>
            <span>Название: </span>Белая гвардия<br>
            <span>Издательство: </span>ООО «Издательство „Эксмо“»<br>
            <span>Год: </span>2010 г<br>
            <span>ISBN: </span>978-5-699-43407-7<br>
            <span>Страниц: </span>352<br>
            <span>Язык:</span> Русский<br>
        </div>
        <div class="blTextBook"><div>
            <p>Роман о семье Турбиных.</p>
            <p>В нашей библиотеке вы можете бесплатно почитать книгу.</p>
        </div></div>
        </div></body></html>
        HTML;

        Http::fake([
            'loveread.ec/book-comments.php*' => Http::response($info),
            'loveread.ec/read_book.php?id=1522&p=1' => Http::response($page1),
            'loveread.ec/read_book.php?id=1522&p=2' => Http::response($page2),
            'www.wikidata.org/*wbsearchentities*' => Http::response(['search' => $wikidata ? [['id' => 'Q835']] : []]),
            'www.wikidata.org/*wbgetentities*' => Http::response(['entities' => ['Q835' => [
                'labels' => ['ar' => ['value' => 'ميخائيل بولغاكوف']],
                'claims' => [
                    'P31' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q5']]]]],
                    'P569' => [['mainsnak' => ['datavalue' => ['value' => ['time' => '+1891-05-15T00:00:00Z']]]]],
                    'P570' => [['mainsnak' => ['datavalue' => ['value' => ['time' => '+1940-03-10T00:00:00Z']]]]],
                    'P1412' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q7737']]]]],
                ],
            ]]]),
        ]);
    }
}
