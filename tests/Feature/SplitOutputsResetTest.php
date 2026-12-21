<?php

namespace Tests\Feature;

use App\Jobs\ProcessTaskJob;
use App\Models\Book;
use App\Models\ProcessingRun;
use App\Models\User;
use App\Services\TextImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * إعادة تقسيم فصول كتاب معالَج: تحذير، ثم حذف كل المخرجات (مع نسخة احتياطية)، ثم معالجة الفصول الجديدة.
 * (كانت مخرجات الفصل القديم تلتصق بالجزء الأول الذي يأخذ اسمه، فيُعرض فيه الفصل كاملًا وتتخطاه المعالجة)
 */
class SplitOutputsResetTest extends TestCase
{
    use RefreshDatabase;

    private Book $book;

    private string $dir = 'extracted_texts/splitbook';

    private string $long;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        Storage::fake('books');
        config(['services.gemini.api_key' => 'test-key']);

        $this->book = Book::create(['book_identify' => 'splitbook', 'book_language' => 'Arabic']);
        $body = fn (string $w) => implode(' ', array_fill(0, 400, $w));
        $this->long = "الفصل الثاني\n\n" . $body('أول') . "\n\n#####\n\nالقسم الثاني\n\n" . $body('ثان');
        Storage::disk('books')->put("{$this->dir}/0001_الفصل_الأول.txt", "الفصل الأول\n\n" . $body('نص'));
        Storage::disk('books')->put("{$this->dir}/0002_الفصل_الثاني.txt", $this->long);

        foreach (['0001_الفصل_الأول.txt', '0002_الفصل_الثاني.txt'] as $file) {
            DB::table('summarized_texts')->insert(['book_id' => $this->book->id, 'original_file' => $file,
                'summarized_text' => "ملخص {$file}", 'target_language' => 'Arabic']);
        }
        DB::table('translated_texts')->insert(['book_id' => $this->book->id, 'original_file' => '0002_الفصل_الثاني.txt',
            'translated_text' => 'whole chapter', 'source_language' => 'Arabic', 'target_language' => 'English']);
        DB::table('book_extras')->insert(['book_id' => $this->book->id, 'original_file' => 'merged_files_0001_الفصل_الأول.txt_0002_الفصل_الثاني.txt',
            'language' => 'Arabic', 'type' => 'reading_guide', 'content' => 'دليل', 'created_at' => now(), 'updated_at' => now()]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('books.manage', 'web');
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin)->withoutVite();
    }

    private function split(array $extra = [])
    {
        return $this->postJson(route('file-manager.split-file'), ['book_id' => 'splitbook', 'filename' => '0002_الفصل_الثاني.txt'] + $extra);
    }

    private function outputs(): int
    {
        return collect(['summarized_texts', 'translated_texts', 'book_extras'])->sum(fn ($t) => DB::table($t)->where('book_id', $this->book->id)->count());
    }

    private function files(): array
    {
        return array_map('basename', Storage::disk('books')->files($this->dir));
    }

    public function test_split_of_a_processed_book_asks_first_and_changes_nothing(): void
    {
        $this->split()
            ->assertStatus(409)
            ->assertJsonPath('needs_reset', true)
            ->assertJsonPath('reset.outputs', 4)
            ->assertJsonPath('reset.types', ['summarize', 'translate', 'reading_guide'])
            ->assertJsonPath('reset.primary_language', 'Arabic')
            ->assertJsonPath('reset.languages', ['Arabic', 'English']);

        $this->assertSame(['0001_الفصل_الأول.txt', '0002_الفصل_الثاني.txt'], $this->files());
        $this->assertSame(4, $this->outputs());
    }

    public function test_confirmed_split_deletes_outputs_with_a_backup_and_reprocesses_the_new_chapters(): void
    {
        $response = $this->split(['reset' => [
            'confirmed' => true, 'reprocess' => true, 'types' => ['summarize'],
            'primary_language' => 'Arabic', 'languages' => ['Arabic'], 'provider' => 'gemini',
        ]])->assertOk()->assertJsonPath('success', true);

        // الجزء الأول أخذ اسم الفصل القديم، ولا يلتصق به ملخصه ولا ترجمته
        $this->assertSame(['0001_الفصل_الأول.txt', '0002_الفصل_الثاني.txt', '0003_القسم_الثاني.txt'], $this->files());
        $this->assertSame(0, $this->outputs());
        $this->assertArrayNotHasKey('backup', $response->json());

        $backup = collect(Storage::disk('books')->directories($this->dir))->first(fn ($d) => str_contains($d, 'backup_split_'));
        $saved = json_decode(Storage::disk('books')->get("{$backup}/outputs_summarized_texts.json"), true);
        $this->assertCount(2, $saved);
        $this->assertSame('whole chapter', json_decode(Storage::disk('books')->get("{$backup}/outputs_translated_texts.json"), true)[0]['translated_text']);

        // معالجة جديدة: ملخص لكل فصل من الثلاثة، لا شيء متخطى
        $run = ProcessingRun::where('book_id', $this->book->id)->sole();
        $this->assertSame('running', $run->status);
        $this->assertFalse((bool) $run->skip_existing);
        $this->assertSame(
            ['0001_الفصل_الأول.txt', '0002_الفصل_الثاني.txt', '0003_القسم_الثاني.txt'],
            $run->tasks()->where('type', 'summarize')->where('status', '!=', 'skipped')->orderBy('original_file')->pluck('original_file')->all()
        );
        Queue::assertPushed(ProcessTaskJob::class);
        $response->assertJsonPath('run_url', route('book-batch.run', ['splitbook', $run->id]));
    }

    public function test_confirmed_split_without_reprocessing_only_deletes(): void
    {
        $this->split(['reset' => ['confirmed' => true, 'reprocess' => false]])->assertOk()->assertJsonPath('run_url', null);

        $this->assertCount(3, $this->files());
        $this->assertSame(0, $this->outputs());
        $this->assertSame(0, ProcessingRun::count());
    }

    public function test_split_is_refused_while_the_book_is_being_processed(): void
    {
        $run = ProcessingRun::create(['book_id' => $this->book->id, 'provider' => 'gemini', 'types' => ['summarize'],
            'primary_language' => 'Arabic', 'languages' => [], 'skip_existing' => false, 'status' => 'running', 'tasks_total' => 1]);

        $this->split(['reset' => ['confirmed' => true, 'reprocess' => false]])
            ->assertStatus(409)
            ->assertJsonPath('message', __('This book is being processed right now (run #:id). Wait for it to finish or cancel it, then split the chapters.', ['id' => $run->id]));
        $this->assertCount(2, $this->files());
        $this->assertSame(4, $this->outputs());
    }

    public function test_book_without_outputs_splits_directly(): void
    {
        foreach (['summarized_texts', 'translated_texts', 'book_extras'] as $t) {
            DB::table($t)->delete();
        }

        $this->split()->assertOk()->assertJsonPath('success', true);
        $this->assertCount(3, $this->files());
    }

    public function test_import_page_rewrite_of_a_processed_book_also_asks_then_resets(): void
    {
        $text = "الفصل الأول\n\nنص الأول\n\nالفصل الثاني\n\nنص الثاني\n\nالقسم الثاني\n\nنص القسم";
        Storage::disk('books')->put('uploads/splitbook.txt', $text);
        $paragraphs = app(TextImportService::class)->paragraphs(Storage::disk('books')->path('uploads/splitbook.txt'));
        $start = fn (string $t) => collect($paragraphs)->search(fn ($p) => $p['t'] === $t);
        $parts = [
            ['start' => 0, 'title' => 'الفصل الأول'],
            ['start' => $start('الفصل الثاني'), 'title' => 'الفصل الثاني'],
            ['start' => $start('القسم الثاني'), 'title' => 'القسم الثاني'],
        ];

        $this->postJson(route('book-import.store', 'splitbook'), ['parts' => $parts, 'mode' => 'rewrite'])
            ->assertStatus(409)->assertJsonPath('needs_reset', true);
        $this->assertSame(4, $this->outputs());

        $this->postJson(route('book-import.store', 'splitbook'), ['parts' => $parts, 'mode' => 'rewrite',
            'reset' => ['confirmed' => true, 'reprocess' => true, 'types' => ['summarize'], 'primary_language' => 'Arabic', 'provider' => 'gemini']])
            ->assertOk();
        $this->assertSame(0, $this->outputs());
        $this->assertCount(3, $this->files());
        $this->assertSame(1, ProcessingRun::where('book_id', $this->book->id)->count());
        $backup = collect(Storage::disk('books')->directories($this->dir))->first(fn ($d) => str_contains($d, 'backup_import_'));
        $this->assertTrue(Storage::disk('books')->exists("{$backup}/outputs_summarized_texts.json"));
    }

    public function test_saved_split_is_shown_again_when_the_import_page_is_reopened(): void
    {
        // فصول أطول من الجزء المقروء للمطابقة، بإزاحة بايت واحد بينها: أحدها على الأقل يُقطع في منتصف حرف
        $body = trim(str_repeat('كلمة عربية طويلة ', 300));
        $text = "الفصل الأول\n\n{$body}\n\nالفصل الثاني\n\n{$body}\n\nxالقسم الأول\n\n{$body}\n\nxxالقسم الثاني\n\n{$body}";
        Storage::disk('books')->put('uploads/splitbook.txt', $text);
        $parts = [['start' => 0, 'title' => 'أول'], ['start' => 2, 'title' => 'ثان'], ['start' => 4, 'title' => 'ثالث'], ['start' => 6, 'title' => 'رابع']];

        $this->postJson(route('book-import.store', 'splitbook'), ['parts' => $parts, 'mode' => 'rewrite',
            'reset' => ['confirmed' => true, 'reprocess' => false]])->assertOk();

        $page = $this->get(route('book-import.show', 'splitbook'))->assertOk();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertSame(4, $page->viewData('current')['matched']);
        $this->assertSame([0 => 'أول', 2 => 'ثان', 4 => 'ثالث', 6 => 'رابع'], (array) $page->viewData('current')['starts']);
    }
}
