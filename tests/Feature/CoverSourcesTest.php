<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCover;
use App\Services\Covers\CoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** مصادر تصميم الغلاف (Claude وGemini والمجاني) واختيار الغلاف المعروض لكل لغة */
class CoverSourcesTest extends TestCase
{
    use RefreshDatabase;

    private function book(): Book
    {
        return Book::create(['book_identify' => 'coverbook', 'book_language' => 'Arabic']);
    }

    public function test_gemini_designs_a_cover_from_the_shared_brief_and_schema(): void
    {
        Storage::fake('public');
        // الرسم (rsvg-convert) في صورة Docker فقط؛ المختبَر هنا التصميم لا الرسم
        $this->mock(\App\Services\Covers\CoverRenderer::class, fn ($m) => $m->shouldReceive('png')
            ->andReturnUsing(function (array $design, string $path) {
                @mkdir(dirname($path), 0777, true);
                file_put_contents($path, 'png');
            }));
        config(['services.gemini.api_key' => 'k', 'services.gemini.model' => 'gemini-3.8-flash']);
        $design = [
            'title' => 'حي بن يقظان', 'subtitle' => '', 'author' => 'ابن طفيل', 'part' => '', 'tagline' => 'رحلة العقل', 'category' => 'فلسفة',
            'palette' => ['background' => '#0d3b36', 'background2' => '#082522', 'accent' => '#c9a227', 'panel' => '#f5efe0', 'text' => '#f5efe0'],
            'pattern' => 'geometric', 'layout' => 'frame',
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($design, JSON_UNESCAPED_UNICODE)]]]]],
            'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 200, 'thoughtsTokenCount' => 100],
        ])]);

        $cover = app(CoverService::class)->generate($this->book(), 'Arabic', 'gemini');

        $this->assertSame(['gemini', 'gemini-3.8-flash', 'حي بن يقظان'], [$cover->source, $cover->model, $cover->design['title']]);
        $this->assertSame(300, $cover->output_tokens);
        $this->assertEqualsWithDelta((1000 * 0.75 + 300 * 3.75) / 1e6, $cover->cost(), 1e-9);
        Storage::disk('public')->assertExists($cover->path);
        Http::assertSent(fn (Request $r) => $r['generationConfig']['responseMimeType'] === 'application/json'
            && in_array('palette', $r['generationConfig']['responseJsonSchema']['required'], true)
            && str_contains($r['contents'][0]['parts'][0]['text'], 'COVER LANGUAGE: Arabic'));
    }

    public function test_unreadable_gemini_design_is_reported_and_nothing_is_saved(): void
    {
        Storage::fake('public');
        config(['services.gemini.api_key' => 'k']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'not json']]]]]])]);

        $this->expectException(\RuntimeException::class);
        try {
            app(CoverService::class)->generate($this->book(), 'Arabic', 'gemini');
        } finally {
            $this->assertSame(0, BookCover::count());
        }
    }

    public function test_language_without_a_cover_shows_the_english_one(): void
    {
        $book = $this->book();
        foreach (['Arabic', 'English', 'French'] as $language) {
            BookCover::create(['book_id' => $book->id, 'language' => $language, 'design' => [], 'path' => "covers/x-{$language}.png", 'source' => 'free']);
        }

        $this->assertSame('French', $book->coverFor('French', 'Arabic')->language);   // غلاف بلغته
        $this->assertSame('English', $book->coverFor('Urdu', 'Arabic')->language);    // لا غلاف: الإنجليزي
        $this->assertSame('Arabic', $book->coverFor('Arabic', 'Arabic')->language);

        BookCover::where('language', 'English')->delete();
        $this->assertSame('Arabic', $book->fresh()->coverFor('Urdu', 'Arabic')->language); // لا إنجليزي: لغة الكتاب
    }
}
