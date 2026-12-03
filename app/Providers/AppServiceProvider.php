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
    }
}
