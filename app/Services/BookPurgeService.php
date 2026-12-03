<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCover;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * حذف كتاب نهائيًا بكل ما يخصه: ملفاته (المرفوع، الفصول، المعالَج، أجزاء PDF، الأغلفة)
 * وسجلاته (المعلومات، المخرجات، السجل، الأجزاء، إعدادات SEO). كان الحذف من لوحة الإدارة
 * يحذف سجل الكتاب وحده ويترك الباقي يتيمًا.
 */
class BookPurgeService
{
    /** الجداول المرتبطة بالكتاب عبر book_id */
    private const TABLES = [
        'summarized_texts', 'translated_texts', 'enhanced_texts', 'formatting_improved_texts',
        'blog_articles', 'book_extras', 'processing_history', 'book_parts', 'seo_metas',
        'book_covers', 'books_info', 'search_chunks',
    ];

    /** ما سيُحذف (للعرض في نافذة التأكيد) */
    public function summary(Book $book): array
    {
        $disk = Storage::disk('books');
        $id = $book->book_identify;
        $outputs = collect(['summarized_texts', 'translated_texts', 'enhanced_texts', 'formatting_improved_texts', 'blog_articles', 'book_extras'])
            ->sum(fn ($t) => DB::table($t)->where('book_id', $book->id)->count());

        return [
            'chapters' => count(glob($disk->path("extracted_texts/{$id}") . '/*.txt') ?: []),
            'outputs' => $outputs,
            'covers' => BookCover::where('book_id', $book->id)->count(),
            'languages' => $book->bookInfos()->count(),
            'upload' => (bool) $this->uploads($id),
        ];
    }

    public function purge(Book $book): void
    {
        if ($book->exists && DB::table('book_parts')->where('book_id', $book->id)->whereIn('status', ['queued', 'processing'])->exists()) {
            throw new RuntimeException(__('Parts of this book are being processed right now. Wait until they finish, then delete it.'));
        }

        $id = basename($book->book_identify);
        if ($id === '' || $id === '.' || $id === '..') {
            throw new RuntimeException('Invalid book identifier.');
        }

        // الأغلفة على القرص العام
        foreach (BookCover::where('book_id', $book->id)->get() as $cover) {
            Storage::disk('public')->delete([$cover->path, $cover->webpPath()]);
        }

        DB::transaction(function () use ($book, $id) {
            foreach (self::TABLES as $table) {
                DB::table($table)->where('book_id', $book->id)->delete();
            }
            DB::table('file_managers')
                ->where(fn ($q) => $q->where('book_folder', $id)
                    ->orWhere('path', 'like', addcslashes($id, '%_\\') . '/%')
                    ->orWhere('path', 'like', 'processed_texts/' . addcslashes($id, '%_\\') . '/%')
                    ->orWhere('path', 'like', 'uploads/' . addcslashes($id, '%_\\') . '.%'))
                ->delete();
            $book->delete();
        });

        // الملفات بعد نجاح حذف السجلات
        $this->deleteFiles($id);

        Cache::forget('sitemap.xml');
    }

    /**
     * مجلد بلا سجل كتاب (مكرر أو بقايا قديمة): حذف ملفاته وسجلات ملفاته فقط
     *
     * @return array{chapters: int, processed: int, parts: bool, upload: bool}
     */
    public function folderSummary(string $id): array
    {
        $disk = Storage::disk('books');
        $id = basename($id);

        return [
            'chapters' => count(glob($disk->path("extracted_texts/{$id}") . '/*.txt') ?: []),
            'processed' => count(glob($disk->path("processed_texts/{$id}") . '/*') ?: []),
            'parts' => $disk->exists("book_parts/{$id}"),
            'upload' => (bool) $this->uploads($id),
        ];
    }

    public function purgeFolder(string $id): void
    {
        $id = basename($id);
        if ($id === '' || $id === '.' || $id === '..') {
            throw new RuntimeException('Invalid folder.');
        }
        if (Book::where('book_identify', $id)->exists()) {
            throw new RuntimeException(__('This folder belongs to a book record. Delete the book instead.'));
        }

        DB::table('file_managers')
            ->where(fn ($q) => $q->where('book_folder', $id)
                ->orWhere('path', 'like', addcslashes($id, '%_\\') . '/%')
                ->orWhere('path', 'like', 'processed_texts/' . addcslashes($id, '%_\\') . '/%')
                ->orWhere('path', 'like', 'uploads/' . addcslashes($id, '%_\\') . '.%'))
            ->delete();
        $this->deleteFiles($id);
    }

    private function deleteFiles(string $id): void
    {
        $disk = Storage::disk('books');
        foreach (['extracted_texts', 'processed_texts', 'book_parts'] as $folder) {
            $disk->deleteDirectory("{$folder}/{$id}");
        }
        $disk->delete($this->uploads($id));
    }

    /** الملف المرفوع الأصلي: uploads/{id}.pdf|txt|docx|epub */
    private function uploads(string $id): array
    {
        $disk = Storage::disk('books');

        return array_values(array_filter(
            array_map(fn ($ext) => "uploads/{$id}.{$ext}", ['pdf', 'txt', 'docx', 'epub']),
            fn ($p) => $disk->exists($p)
        ));
    }
}
