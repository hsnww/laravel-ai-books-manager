<?php

namespace App\Jobs;

use App\Models\Book;
use App\Services\Search\SearchIndexer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * إعادة بناء فهرس البحث لكتاب. فريدة لكل كتاب ومؤجلة دقيقة: مئات المخرجات التي تنتجها
 * المعالجة الدفعية تُنتج إعادة فهرسة واحدة بعد هدوئها، لا مئات.
 */
class ReindexBookJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** القفل الفريد يُحرر عند بدء التنفيذ، فتغييرات أثناء الفهرسة تجدول فهرسة لاحقة */
    public int $uniqueFor = 600;

    public function __construct(public int $bookId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->bookId;
    }

    /** يُجدول إعادة فهرسة الكتاب بعد دقيقة (مرة واحدة مهما تكرر الطلب) */
    public static function schedule(int|string|null $bookId): void
    {
        if ($bookId) {
            static::dispatch((int) $bookId)->delay(now()->addMinute());
        }
    }

    public function handle(SearchIndexer $indexer): void
    {
        $book = Book::find($this->bookId);

        $book ? $indexer->indexBook($book) : $indexer->forget($this->bookId);
    }
}
