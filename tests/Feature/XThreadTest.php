<?php

namespace Tests\Feature;

use App\Models\AiPrompt;
use App\Models\Book;
use App\Models\BookExtra;
use App\Models\BookInfo;
use App\Models\SummarizedText;
use App\Models\User;
use App\Services\Batch\BatchPlanner;
use App\Services\Batch\BatchRunner;
use App\Support\XThreadRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * سلسلة X: تبدأ بتعريف الكتاب ومؤلفه ورابطه ولا تكررهما، بنمطين:
 * سلسلة لكل فصل بعدد تغريدات مختار، أو سلسلة للكتاب بتغريدة لكل فصل ورابط صفحته.
 */
class XThreadTest extends TestCase
{
    use RefreshDatabase;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('books');
        $this->withoutVite();
        config(['services.gemini.api_key' => 'test-key', 'services.gemini.model' => 'gemini-3.8-flash']);
        $this->book = Book::create(['book_identify' => 'threadbook', 'slug' => 'threadbook', 'book_language' => 'Arabic',
            'rights_status' => 'protected', 'is_published' => true]);
        BookInfo::create(['book_id' => $this->book->id, 'title' => 'كتاب الصبر', 'author' => 'ابن حزم', 'language' => 'Arabic']);
        foreach (['0001_الصبر.txt', '0002_الشكر.txt', '0003_الرضا.txt'] as $file) {
            Storage::disk('books')->put("extracted_texts/threadbook/{$file}", str_repeat("نص فصل {$file}. ", 60));
        }
    }

    private function batchOptions(array $thread, array $types = ['x_thread'], ?array $files = null): array
    {
        return ['types' => $types, 'primary_language' => 'Arabic', 'languages' => ['English'], 'files' => $files,
            'skip_existing' => true, 'provider' => 'gemini', 'x_thread' => XThreadRules::normalize($thread)];
    }

    private function gemini(string $text): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 300],
        ])]);
    }

    private function sentPrompt(): string
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->data()['contents'][0]['parts'][0]['text'])->first();
    }

    public function test_the_default_prompt_keeps_its_rules_but_takes_the_new_structure(): void
    {
        $prompt = AiPrompt::where('prompt_type', 'x_thread')->where('language', 'arabic')->value('prompt_text');

        $chapter = XThreadRules::apply($prompt, ['mode' => 'chapter', 'tweets' => 4], 'arabic', 'كتاب الصبر', 'ابن حزم');

        $this->assertStringNotContainsString('من 5 إلى 8 تغريدات', $chapter);
        $this->assertStringNotContainsString('التغريدة الأولى خطّاف', $chapter);
        $this->assertStringContainsString('عدد التغريدات 5 بالضبط', $chapter);
        $this->assertStringContainsString('«كتاب الصبر» ومؤلفه ابن حزم', $chapter);
        $this->assertStringContainsString('{book_link}', $chapter);
        $this->assertStringContainsString('لا تكرر عنوان الكتاب ولا اسم المؤلف', $chapter);
        $this->assertStringContainsString("{copyright_rules}\n\nالتنسيق المطلوب", $chapter); // الفقرات باقية

        $perChapter = XThreadRules::apply($prompt, ['mode' => 'per_chapter', 'chapters' => [1, 2, 3]], 'arabic', 'كتاب الصبر', 'ابن حزم');
        $this->assertStringContainsString('عدد التغريدات 4 بالضبط', $perChapter);
        $this->assertStringNotContainsString('{link', $perChapter);
        $this->assertStringContainsString('لا روابط ولا رموز روابط', $perChapter);
        $this->assertStringContainsString('لا تذكر في التغريدات التالية رقم الفصل ولا عنوانه', $perChapter);
        $this->assertStringNotContainsString('{link}', $chapter); // الرابط الوحيد في التغريدة الأولى

        $english = AiPrompt::where('prompt_type', 'x_thread')->where('language', 'english')->value('prompt_text');
        $this->assertStringNotContainsString('5 to 8 posts', XThreadRules::apply($english, null, 'english', 'Patience', 'Ibn Hazm'));
    }

    public function test_a_thread_for_each_chapter_has_the_chosen_number_of_posts(): void
    {
        Queue::fake();
        $run = app(BatchPlanner::class)->create($this->book, $this->batchOptions(['mode' => 'chapter', 'tweets' => 3]), null);

        $primary = $run->tasks()->where('type', 'x_thread')->where('language', 'Arabic')->get();
        $this->assertSame(['chapter'], $primary->pluck('input_kind')->unique()->values()->all());
        $this->assertCount(3, $primary);
        $this->assertSame(['mode' => 'chapter', 'tweets' => 3, 'chapters' => []], $run->options['x_thread']);

        $this->gemini("العنوان: الصبر\n1/4 تعريف بالكتاب {book_link}\n2/4 فكرة\n3/4 فكرة\n4/4 فكرة أخيرة");
        $task = $primary->first();
        $task->update(['status' => 'processing']);
        $result = app(BatchRunner::class)->execute($task->fresh());

        $this->assertTrue($result['success'], (string) $result['error']);
        $this->assertStringContainsString('عدد التغريدات 4 بالضبط', $this->sentPrompt());
        $thread = BookExtra::where('type', 'x_thread')->firstOrFail();
        $this->assertCount(4, $thread->tweets());
        $this->assertArrayNotHasKey('mode', $thread->data);
    }

    public function test_one_thread_for_the_book_has_a_post_per_chapter_from_the_summaries(): void
    {
        Queue::fake();
        SummarizedText::create(['book_id' => $this->book->id, 'original_file' => '0001_الصبر.txt', 'title' => 'الصبر',
            'summarized_text' => 'الصبر مفتاح الفرج.', 'target_language' => 'Arabic']);

        $run = app(BatchPlanner::class)->create($this->book, $this->batchOptions(['mode' => 'per_chapter'], ['x_thread'], ['0001_الصبر.txt', '0002_الشكر.txt']), null);

        // مهمة واحدة للكتاب (وترجمتها)، وملخص الفصل الناقص يُضاف
        $thread = $run->tasks()->where('type', 'x_thread')->get();
        $this->assertSame(['summaries', 'translate_of'], $thread->pluck('input_kind')->all());
        $this->assertSame(['0002_الشكر.txt'], $run->tasks()->where('type', 'summarize')->pluck('original_file')->all());

        SummarizedText::create(['book_id' => $this->book->id, 'original_file' => '0002_الشكر.txt', 'title' => 'الشكر',
            'summarized_text' => 'الشكر يزيد النعم.', 'target_language' => 'Arabic']);
        $this->gemini("العنوان: الكتاب في ثلاث تغريدات\n1/3 تعريف {book_link}\n2/3 الفصل 1: الصبر {link:1}\n3/3 الفصل 2: الشكر {link:2}");
        $task = $thread->first();
        $task->update(['status' => 'processing']);
        $result = app(BatchRunner::class)->execute($task->fresh());

        $this->assertTrue($result['success'], (string) $result['error']);
        $prompt = $this->sentPrompt();
        $this->assertStringContainsString('عدد التغريدات 3 بالضبط', $prompt);
        $this->assertStringContainsString('## [1] الصبر', $prompt);
        $this->assertStringContainsString('## [2] الشكر', $prompt);
        $saved = BookExtra::where('type', 'x_thread')->firstOrFail();
        $this->assertSame(['per_chapter', [1, 2]], [$saved->data['mode'], $saved->data['chapters']]);
    }

    public function test_the_thread_page_fills_the_book_link_and_each_chapter_link(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Spatie\Permission\Models\Permission::findOrCreate('books.manage', 'web');
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        SummarizedText::create(['book_id' => $this->book->id, 'original_file' => '0002_الشكر.txt', 'title' => 'الشكر',
            'summarized_text' => 'الشكر يزيد النعم.', 'target_language' => 'Arabic']);
        BookExtra::create(['book_id' => $this->book->id, 'original_file' => 'merged_files_0001_الصبر.txt_0002_الشكر.txt', 'language' => 'Arabic',
            'type' => 'x_thread', 'title' => 'سلسلة', 'content' => '...',
            'data' => ['tweets' => ['1/2 تعريف {book_link}', '2/2 الفصل 2: الشكر {link:2}'], 'mode' => 'per_chapter', 'chapters' => [2]]]);

        $response = $this->actingAs($admin)->get(route('book-social.show', 'threadbook'))->assertOk();

        $html = html_entity_decode($response->getContent());
        $this->assertStringNotContainsString('{book_link}', $html);
        $this->assertStringNotContainsString('{link:2}', $html);
        $site = app(\App\Services\BookSiteService::class);
        $chapter = $site->outline($this->book, 'Arabic')->firstWhere('number', 2);
        $this->assertStringContainsString($site->url($this->book, 'Arabic', 'book') . '?utm_source=x', $html);
        $this->assertStringContainsString($site->url($this->book, 'Arabic', 'summary', $chapter) . '?utm_source=x', $html);
        $response->assertSee(__('One post per chapter'));
    }

    public function test_the_batch_page_offers_clear_all_and_the_thread_options(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Spatie\Permission\Models\Permission::findOrCreate('books.manage', 'web');
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin);

        $this->get(route('book-batch.show', 'threadbook'))->assertOk()
            ->assertSee(__('Clear all'))->assertSee(__('One thread for the book: one post per chapter'));

        $payload = ['types' => ['x_thread'], 'primary_language' => 'Arabic', 'languages' => [], 'files' => [],
            'skip_existing' => true, 'provider' => 'gemini'];
        $perChapter = $this->postJson(route('book-batch.estimate', 'threadbook'), $payload + ['x_thread_mode' => 'per_chapter'])->assertOk();
        $this->assertSame(4, $perChapter->json('calls')); // 3 ملخصات ناقصة + سلسلة واحدة
        $chapters = $this->postJson(route('book-batch.estimate', 'threadbook'), $payload + ['x_thread_mode' => 'chapter', 'x_thread_tweets' => 8])->assertOk();
        $this->assertSame(3, $chapters->json('calls'));
        $this->postJson(route('book-batch.estimate', 'threadbook'), $payload + ['x_thread_tweets' => 40])->assertUnprocessable();
    }
}
