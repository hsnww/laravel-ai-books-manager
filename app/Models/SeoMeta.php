<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/** قيم SEO يدوية لصفحة من موقع الكتاب؛ الحقول الفارغة تعني "استخدم القيمة المولّدة" */
class SeoMeta extends Model
{
    public const PAGES = ['book', 'chapter', 'summaries', 'summary', 'key_points', 'key_point', 'articles', 'article', 'reading_guide', 'glossary'];

    protected $fillable = ['book_id', 'language', 'page', 'page_key', 'title', 'description', 'keywords', 'noindex'];

    protected $casts = ['noindex' => 'boolean'];

    protected static function booted(): void
    {
        // صفحات الفهرس لا مفتاح لها (الحقل يُخفى في النموذج فلا يُرسل)
        static::saving(function (SeoMeta $meta) {
            if (! in_array($meta->page, ['chapter', 'summary', 'key_point', 'article'], true)) {
                $meta->page_key = '';
            }
            $meta->page_key ??= '';
        });

        // منع الفهرسة يغيّر محتوى خريطة الموقع
        static::saved(fn () => Cache::forget('sitemap.xml'));
        static::deleted(fn () => Cache::forget('sitemap.xml'));
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** @return array<string, string> */
    public static function pageLabels(): array
    {
        return [
            'book' => __('Book home'),
            'chapter' => __('Chapter'),
            'summaries' => __('Summaries index'),
            'summary' => __('Chapter summary'),
            'key_points' => __('Key points index'),
            'key_point' => __('Chapter key points'),
            'articles' => __('Articles index'),
            'article' => __('Article'),
            'reading_guide' => __('Reading guide'),
            'glossary' => __('Glossary'),
        ];
    }
}
