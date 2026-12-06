<?php

namespace Tests\Feature;

use App\Jobs\ProcessTaskJob;
use App\Models\Book;
use App\Models\BookExtra;
use App\Models\ProcessingRun;
use App\Models\SummarizedText;
use App\Services\Batch\BatchRunner;
use App\Services\Batch\InputBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** الترجمة في المعالجة الدفعية تجد مصدرها العربي المحفوظ من جلسة سابقة */
class BatchTranslationSourceTest extends TestCase
{
    use RefreshDatabase;

    private function run_(Book $book): ProcessingRun
    {
        return ProcessingRun::create(['book_id' => $book->id, 'provider' => 'local', 'types' => ['summarize'], 'primary_language' => 'Arabic',
            'languages' => ['English'], 'skip_existing' => false, 'status' => 'running', 'tasks_total' => 2]);
    }

    public function test_book_level_output_saved_under_other_files_is_translated(): void
    {
        $book = Book::create(['book_identify' => 'wealthbook', 'book_language' => 'ar']);
        // حُفظ من بداية كتاب سابقة (قبل إعادة تقسيم النص)
        BookExtra::create(['book_id' => $book->id, 'original_file' => 'merged_files_0001_old.txt_0002_old.txt', 'language' => 'ar',
            'type' => 'audience', 'title' => 'لمن هذا الكتاب', 'content' => 'لطلاب الاقتصاد']);

        $text = app(InputBuilder::class)->primaryOutput($book, 'audience', 'merged_files_0003_new.txt_0004_new.txt', 'Arabic');

        $this->assertStringContainsString('لطلاب الاقتصاد', $text);
    }

    public function test_chapter_article_is_not_taken_for_book_article(): void
    {
        $book = Book::create(['book_identify' => 'artbook', 'book_language' => 'ar']);
        \DB::table('blog_articles')->insert(['book_id' => $book->id, 'original_file' => 'merged_files_0005_one.txt', 'target_language' => 'Arabic',
            'title' => 'مقال فصل', 'article_content' => 'نص', 'created_at' => now(), 'updated_at' => now()]);

        $this->expectException(\RuntimeException::class);
        app(InputBuilder::class)->primaryOutput($book, 'book_article', 'merged_files_0001_a.txt_0002_b.txt', 'Arabic');
    }

    public function test_translation_uses_saved_source_when_regenerating_it_failed(): void
    {
        Queue::fake();
        $book = Book::create(['book_identify' => 'endnotes', 'book_language' => 'ar']);
        SummarizedText::create(['book_id' => $book->id, 'original_file' => '0095_Endnotes.txt', 'title' => 'الحواشي',
            'summarized_text' => 'ملخص سابق', 'target_language' => 'Arabic']);
        $run = $this->run_($book);
        $source = $run->tasks()->create(['type' => 'summarize', 'language' => 'Arabic', 'input_kind' => 'chapter',
            'original_file' => '0095_Endnotes.txt', 'status' => 'failed', 'error' => 'النص أطول من سياق النموذج المحلي']);
        $translation = $run->tasks()->create(['type' => 'summarize', 'language' => 'English', 'input_kind' => 'translate_of',
            'original_file' => '0095_Endnotes.txt', 'depends_on' => $source->id, 'status' => 'pending']);

        app(BatchRunner::class)->advance($run);

        $this->assertSame('queued', $translation->fresh()->status);
        Queue::assertPushed(ProcessTaskJob::class);
    }

    public function test_translation_fails_when_source_failed_and_none_saved(): void
    {
        Queue::fake();
        $book = Book::create(['book_identify' => 'nosource', 'book_language' => 'ar']);
        $run = $this->run_($book);
        $source = $run->tasks()->create(['type' => 'summarize', 'language' => 'Arabic', 'input_kind' => 'chapter',
            'original_file' => '0095_Endnotes.txt', 'status' => 'failed']);
        $translation = $run->tasks()->create(['type' => 'summarize', 'language' => 'English', 'input_kind' => 'translate_of',
            'original_file' => '0095_Endnotes.txt', 'depends_on' => $source->id, 'status' => 'pending']);

        app(BatchRunner::class)->advance($run);

        $this->assertSame('failed', $translation->fresh()->status);
        Queue::assertNothingPushed();
    }
}
