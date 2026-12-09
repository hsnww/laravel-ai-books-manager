<?php

namespace App\Services\Covers;

use App\Models\Book;
use App\Models\BookCover;
use App\Services\BookSiteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * إنشاء غلاف كتاب بلغة محددة: بتصميم النموذج المحلي (الافتراضي) أو Claude أو Gemini، أو بتصميم مجاني من لوحات جاهزة،
 * ثم رسمه PNG وحفظه (غلاف واحد لكل كتاب ولغة؛ إعادة التصميم تستبدله).
 */
class CoverService
{
    public function __construct(
        private BookSiteService $site,
        private CoverRenderer $renderer,
        private ClaudeCoverDesigner $claude,
        private GeminiCoverDesigner $gemini,
        private LocalCoverDesigner $local,
    ) {
    }

    /**
     * @param  'local'|'claude'|'gemini'|'free'  $source
     */
    public function generate(Book $book, string $language, string $source, ?string $part = null, ?string $note = null, array $style = []): BookCover
    {
        $info = $this->site->info($book, $language);
        $own = $this->site->normalizeLanguage($book->book_language) ?? 'Arabic';
        $original = $this->site->info($book, $own) ?? $info;
        $usage = ['model' => null, 'input_tokens' => 0, 'output_tokens' => 0];

        if (in_array($source, ['local', 'claude', 'gemini'], true)) {
            $designer = match ($source) { 'local' => $this->local, 'claude' => $this->claude, default => $this->gemini };
            $result = $designer->design([
                'title' => $original?->title ?: $book->book_identify,
                // العنوان الفرعي الذي حدده المدير: يُترجم ولا يُختصر أو يُستبدل
                'subtitle' => $info?->language === $language && $info?->subtitle ? $info->subtitle : $original?->subtitle,
                'author' => $original?->author,
                'summary' => $original?->book_summary ?: $info?->book_summary,
                'book_language' => $own,
            ], $language, $part, $note);

            $design = $result['design'];
            $usage = ['model' => $result['model'], 'input_tokens' => $result['input_tokens'], 'output_tokens' => $result['output_tokens']];

            Log::info('Book cover designed by AI', ['source' => $source, 'book' => $book->book_identify, 'language' => $language] + $usage);
        } else {
            // مجاني: ألوان ثابتة لكل كتاب من لوحات جاهزة، والنصوص من معلومات الكتاب بهذه اللغة إن وُجدت
            $design = CoverPalettes::forKey($book->book_identify) + [
                'title' => $info?->title ?: $book->book_identify,
                'author' => $info?->author,
                'part' => $part,
                'subtitle' => (string) $info?->subtitle,
                // أول جملة من نبذة الكتاب سطرًا تعريفيًا قصيرًا
                'tagline' => $this->firstSentence($info?->book_summary),
                'category' => '',
            ];
        }

        // مظهر اختاره المدير (لون الخلفية والخطوط والإطار) يتقدم على اختيار المصمم
        $design['style'] = $style;

        $existing = BookCover::where('book_id', $book->id)->where('language', $language)->first();

        return $this->save($book, $language, $design, $existing, ['source' => $source] + $usage);
    }

    /**
     * إعادة رسم غلاف محفوظ بتصميمه دون استدعاء الذكاء الاصطناعي (تعديل يدوي، أو تحديث اسم الملف ونسخة WebP
     * بعد تغيير طريقة التسمية)
     */
    public function rerender(BookCover $cover, array $changes = []): BookCover
    {
        $book = $cover->book()->firstOrFail();

        return $this->save($book, $cover->language, array_replace_recursive($cover->design, $changes), $cover, []);
    }

    /** تغيير مظهر غلاف محفوظ (الخلفية والخطوط والإطار) بلا إعادة تصميم ولا تكلفة */
    public function restyle(BookCover $cover, array $style): BookCover
    {
        $design = $cover->design;
        $design['style'] = $style;

        return $this->save($cover->book()->firstOrFail(), $cover->language, $design, $cover, []);
    }

    /** يرسم PNG باسم وصفي ونسخة WebP، ويحذف ملفات الاسم القديم إن تغيّر */
    private function save(Book $book, string $language, array $design, ?BookCover $existing, array $attributes): BookCover
    {
        $design = CoverRenderer::normalize($design);
        $path = BookCover::pathFor($book->book_identify, $language, $design['title']);
        $disk = Storage::disk('public');

        $this->renderer->png($design, $disk->path($path));
        $this->webp($disk->path($path));

        if ($existing && $existing->path !== $path) {
            $disk->delete([$existing->path, $existing->webpPath()]);
        }

        $cover = BookCover::updateOrCreate(
            ['book_id' => $book->id, 'language' => $language],
            ['design' => $design, 'path' => $path] + $attributes
        );
        $cover->touch(); // رقم نسخة جديد في الرابط حتى لو لم يتغير شيء في السجل

        Cache::forget('sitemap.xml');

        return $cover;
    }

    /** نسخة WebP للعرض في الموقع: نحو ربع حجم PNG بجودة مرئية مماثلة */
    private function webp(string $pngPath): void
    {
        if (! function_exists('imagewebp')) {
            return;
        }

        $image = @imagecreatefrompng($pngPath);
        if (! $image) {
            return;
        }

        imagepalettetotruecolor($image);
        imagewebp($image, preg_replace('/\.png$/', '.webp', $pngPath), 85);
    }

    private function firstSentence(?string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
        if ($text === '') {
            return '';
        }

        $sentence = preg_split('/(?<=[.!؟?])\s/u', $text)[0];

        return mb_strlen($sentence) <= 130 ? $sentence : '';
    }

    public function delete(BookCover $cover): void
    {
        Storage::disk('public')->delete([$cover->path, $cover->webpPath()]);
        $cover->delete();
        Cache::forget('sitemap.xml');
    }
}
