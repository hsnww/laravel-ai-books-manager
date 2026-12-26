<?php

namespace App\Providers;

use App\Jobs\ReindexBookJob;
use App\Models\BlogArticle;
use App\Models\Book;
use App\Models\BookExtra;
use App\Models\BookInfo;
use App\Models\EnhancedText;
use App\Models\FormattingImprovedText;
use App\Models\SummarizedText;
use App\Models\TranslatedText;
use App\Support\PageCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** مخرجات الكتاب التي يفهرسها البحث: أي حفظ أو حذف يعيد فهرسة الكتاب (مرة بعد دقيقة) */
    private const INDEXED = [
        SummarizedText::class, EnhancedText::class, TranslatedText::class, FormattingImprovedText::class,
        BlogArticle::class, BookExtra::class, BookInfo::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (self::INDEXED as $model) {
            $model::saved(fn ($row) => ReindexBookJob::schedule($row->book_id));
            $model::deleted(fn ($row) => ReindexBookJob::schedule($row->book_id));
        }

        // الفصول المخفية ولغة الكتاب تُخزن في الفهرس. (النشر والحقوق تُطبق وقت البحث فلا تحتاجه)
        Book::updated(function (Book $book) {
            if ($book->wasChanged(['hidden_chapters', 'book_language'])) {
                ReindexBookJob::schedule($book->id);
            }
        });
        Book::deleted(fn (Book $book) => DB::table('search_chunks')->where('book_id', $book->id)->delete());

        // الصفحات المخزنة (PageCache): تغيّر محتوى كتاب يبطل صفحاته فورًا. الرئيسية والمكتبة لا تُبطَلان
        // بكل مخرَج (المعالجة الدفعية تحفظ مخرجًا كل ثوانٍ فلا تبقى لهما نسخة): أعدادهما تتأخر حتى
        // نصف ساعة (LISTING_TTL)، ونشر كتاب أو إخفاؤه أو غلافه يبطلهما فورًا
        foreach ([...self::INDEXED, \App\Models\SeoMeta::class, \App\Models\Rating::class, \App\Models\Comment::class] as $model) {
            $model::saved(fn ($row) => PageCache::bumpBook($row->book_id));
            $model::deleted(fn ($row) => PageCache::bumpBook($row->book_id));
        }
        foreach (['saved', 'deleted'] as $event) {
            \App\Models\BookCover::$event(function ($cover) {
                PageCache::bumpBook($cover->book_id);
                PageCache::bumpListing();
            });
        }
        Book::saved(function (Book $book) {
            PageCache::bumpBook($book->id);
            PageCache::bumpListing();
        });
        Book::deleted(fn () => PageCache::bumpListing());
        // نُشر محتوى كتاب بلغة جديدة: تُكمَل صفحات مؤلفيه بتلك اللغة (فحص رخيص في الكاش، ولا يوقف المعالجة أبدًا)
        foreach ([\App\Models\SummarizedText::class, \App\Models\FormattingImprovedText::class] as $model) {
            $model::created(function ($row) {
                try {
                    \App\Jobs\AuthorLanguagesJob::queueForBook((int) $row->book_id, $row->target_language);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Author languages check failed: ' . $e->getMessage());
                }
            });
        }

        // إعدادات الموقع والتصنيفات والسلاسل تظهر في كل مكان
        foreach ([\App\Models\SiteSetting::class, \App\Models\Category::class, \App\Models\BookSeries::class] as $model) {
            $model::saved(fn () => PageCache::bumpAll());
            $model::deleted(fn () => PageCache::bumpAll());
        }
    }
}
