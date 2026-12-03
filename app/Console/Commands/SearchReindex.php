<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\Search\SearchIndexer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * يبني فهرس البحث مباشرة (بلا طابور): للبناء الأول بعد النشر، أو لإصلاح كتاب.
 *   php artisan search:reindex --all
 *   php artisan search:reindex book0123_20261130101010
 */
class SearchReindex extends Command
{
    protected $signature = 'search:reindex {book? : معرّف الكتاب (book_identify) أو رقمه} {--all : كل الكتب}';

    protected $description = 'Rebuild the content search index for one book or all books';

    public function handle(SearchIndexer $indexer): int
    {
        $key = $this->argument('book');
        if (! $key && ! $this->option('all')) {
            $this->error('Pass a book identifier or --all.');

            return self::INVALID;
        }

        $books = $key
            ? Book::where('book_identify', $key)->orWhere('id', is_numeric($key) ? (int) $key : 0)->get()
            : Book::orderBy('id')->get();

        if ($books->isEmpty()) {
            $this->error('No book found.');

            return self::FAILURE;
        }

        if ($this->option('all')) {
            // قطع لكتب لم تعد موجودة
            DB::table('search_chunks')->whereNotIn('book_id', $books->pluck('id'))->delete();
        }

        $total = 0;
        $bar = $this->output->createProgressBar($books->count());
        foreach ($books as $book) {
            $total += $indexer->indexBook($book);
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->info("Indexed {$books->count()} book(s), {$total} chunk(s).");

        return self::SUCCESS;
    }
}
