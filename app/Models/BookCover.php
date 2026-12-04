<?php

namespace App\Models;

use App\Services\BookSiteService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class BookCover extends Model
{
    public const WIDTH = 400;

    public const HEIGHT = 600;

    protected $fillable = ['book_id', 'language', 'design', 'path', 'source', 'model', 'input_tokens', 'output_tokens'];

    protected $casts = ['design' => 'array'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * اسم ملف وصفي (يقرؤه Google إشارةً لمحتوى الصورة):
     * covers/book3117_…/كليلة-ودمنة-غلاف-ar.png و covers/book3785_…/the-art-of-war-cover-en.png
     */
    public static function pathFor(string $bookIdentify, string $language, string $title): string
    {
        $site = app(BookSiteService::class);
        $slug = $site->slugify($title, 60) ?: 'book';
        $word = $language === 'Arabic' ? 'غلاف' : 'cover';

        return sprintf('covers/%s/%s-%s-%s.png', $bookIdentify, $slug, $word, $site->code($language));
    }

    /** نسخة WebP بجانب PNG: أخف بكثير للعرض داخل الموقع */
    public function webpPath(): string
    {
        return preg_replace('/\.png$/', '.webp', $this->path);
    }

    /** رابط PNG (للتنزيل والمشاركة og:image وخريطة الموقع) */
    public function url(): string
    {
        return $this->publicUrl($this->path);
    }

    public function webpUrl(): ?string
    {
        return Storage::disk('public')->exists($this->webpPath()) ? $this->publicUrl($this->webpPath()) : null;
    }

    /** نص بديل وصفي بلغة الغلاف: "غلاف كتاب كليلة ودمنة — عبد الله بن المقفع" */
    public function alt(): string
    {
        $title = $this->design['title'] ?? '';
        $author = $this->design['author'] ?? '';
        $part = $this->design['part'] ?? '';

        $alt = $this->language === 'Arabic'
            ? trim("غلاف كتاب {$title}" . ($part ? "، {$part}" : ''))
            : trim("Book cover: {$title}" . ($part ? ", {$part}" : ''));

        return $author ? "{$alt} — {$author}" : $alt;
    }

    /** التكلفة التقريبية بالدولار: Gemini بسعر نموذجه، وClaude بأسعار Sonnet 5.5 (2$ / 10$ لكل مليون رمز) */
    public function cost(): float
    {
        [$in, $out] = $this->source === 'gemini'
            ? (config('services.ai.prices')[$this->model] ?? config('services.ai.prices.gemini', [0.75, 3.75]))
            : [2, 10];

        return ($this->input_tokens * $in + $this->output_tokens * $out) / 1_000_000;
    }

    /**
     * رابط مُرمَّز (الأسماء العربية بصيغة %D9…) مع رقم نسخة حتى لا يعرض المتصفح
     * الغلاف القديم من ذاكرته بعد إعادة التصميم.
     */
    private function publicUrl(string $path): string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));

        return Storage::disk('public')->url($encoded) . '?v=' . $this->updated_at?->timestamp;
    }
}
