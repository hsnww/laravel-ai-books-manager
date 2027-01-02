<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\SummarizedText;
use App\Services\SeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** وصف الصفحات في نتائج البحث: طول كافٍ بكل اللغات، بلا ترويسة المصدر ولا عبارة بلغة أخرى. */
class MetaDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private function describe(string $text): string
    {
        return app(SeoService::class)->describe($text);
    }

    private function metaOf(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<meta name="description" content="([^"]*)"/', $html, $m));

        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function test_length_is_counted_in_characters_for_every_script(): void
    {
        $this->assertSame(160, mb_strlen($this->describe(str_repeat('戏剧哈姆雷特', 60))));
        $this->assertSame('نص قصير.', $this->describe('نص قصير.'));

        $text = $this->describe(str_repeat('wonderful ', 40));
        $this->assertLessThanOrEqual(160, mb_strlen($text));
        $this->assertStringEndsWith('wonderful…', $text);
    }

    public function test_source_site_header_is_dropped_from_the_start_only(): void
    {
        $header = 'الصفحة 17 Книги автора: Иван Тургенев Онлайн книга «Отцы и дети» − 🔢 Страница 📃 Cтраница 17 ';
        $this->assertSame('Музыка умолкла.', $this->describe($header . 'Музыка умолкла.'));

        $plain = 'Он открыл дверь. Страница 17 лежала на столе.';
        $this->assertSame($plain, $this->describe($plain));
        // صفحة ليس فيها إلا الترويسة: لا يبقى الوصف فارغًا
        $this->assertNotSame('', $this->describe($header));
    }

    public function test_section_page_in_another_language_has_no_english_lead(): void
    {
        $this->withoutVite();
        Storage::fake('books');
        Cache::flush();
        $book = Book::create(['book_identify' => 'hamlet', 'slug' => 'hamlet', 'book_language' => 'English',
            'rights_status' => 'public_domain', 'is_published' => true]);
        foreach (['German' => 'Erster Akt', 'English' => 'First act'] as $language => $chapter) {
            Storage::disk('books')->put('extracted_texts/hamlet/0001_act.txt', 'Act one.');
            SummarizedText::create(['book_id' => $book->id, 'original_file' => '0001_act.txt', 'title' => $chapter,
                'summarized_text' => 'Text.', 'target_language' => $language]);
            BookInfo::create(['book_id' => $book->id, 'title' => 'Hamlet', 'author' => 'William Shakespeare', 'language' => $language]);
        }

        $german = $this->metaOf('/books/hamlet/german/summary');
        $this->assertStringStartsWith('Hamlet — William Shakespeare: ', $german);
        $this->assertStringNotContainsString('Summary of', $german);
        $this->assertStringStartsWith('Summary of the book Hamlet: ', $this->metaOf('/books/hamlet/english/summary'));
    }

    public function test_legal_pages_have_full_descriptions(): void
    {
        $this->withoutVite();
        foreach (['/privacy', '/terms'] as $url) {
            foreach (['ar', 'en'] as $lang) {
                $this->flushSession();
                $length = mb_strlen($this->metaOf("{$url}?lang={$lang}"));
                $this->assertGreaterThanOrEqual(110, $length, "{$url} {$lang}");
                $this->assertLessThanOrEqual(165, $length, "{$url} {$lang}");
            }
        }
    }
}
