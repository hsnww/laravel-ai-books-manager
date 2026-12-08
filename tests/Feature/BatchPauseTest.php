<?php

namespace Tests\Feature;

use App\Jobs\ProcessTaskJob;
use App\Models\Book;
use App\Models\ProcessingRun;
use App\Models\User;
use App\Services\Batch\BatchRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** إيقاف المعالجة الدفعية مؤقتًا ثم استئنافها من حيث توقفت */
class BatchPauseTest extends TestCase
{
    use RefreshDatabase;

    private Book $book;

    private ProcessingRun $run;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        $this->book = Book::create(['book_identify' => 'pausebook', 'book_language' => 'Arabic']);
        $this->run = ProcessingRun::create(['book_id' => $this->book->id, 'provider' => 'gemini', 'types' => ['summarize'],
            'primary_language' => 'Arabic', 'languages' => [], 'skip_existing' => false, 'status' => 'running', 'tasks_total' => 3]);
        foreach (['0001_a.txt', '0002_b.txt', '0003_c.txt'] as $file) {
            $this->run->tasks()->create(['type' => 'summarize', 'language' => 'Arabic', 'input_kind' => 'chapter',
                'original_file' => $file, 'status' => 'pending']);
        }
    }

    private function statuses(): array
    {
        return $this->run->tasks()->orderBy('id')->pluck('status')->all();
    }

    public function test_paused_run_sends_nothing_and_resume_continues(): void
    {
        $runner = app(BatchRunner::class);
        $runner->advance($this->run);
        $this->assertSame(['queued', 'queued', 'queued'], $this->statuses());
        Queue::assertPushed(ProcessTaskJob::class, 3);

        // أحد العمال يعالج المهمة الأولى الآن، ثم يُوقف المستخدم التشغيلة
        $first = $this->run->tasks()->orderBy('id')->first();
        $first->update(['status' => 'processing']);
        $this->assertTrue($runner->pause($this->run));
        $this->assertSame('paused', $this->run->fresh()->status);

        // الرسائل المرسلة قبل الإيقاف: تعود مهامها إلى الانتظار دون استدعاء النموذج
        foreach ($this->run->tasks()->where('status', 'queued')->get() as $task) {
            app()->call([new ProcessTaskJob($task->id), 'handle']);
        }
        Http::assertNothingSent();
        $this->assertSame(['processing', 'pending', 'pending'], $this->statuses());

        // المهمة الجارية تكمل، ولا يُرسل غيرها، وتبقى التشغيلة موقوفة
        $runner->complete($first->fresh(), ['success' => true, 'error' => null, 'input_tokens' => 10, 'output_tokens' => 5, 'retryable' => false]);
        $this->assertSame(['done', 'pending', 'pending'], $this->statuses());
        $this->assertSame('paused', $this->run->fresh()->status);
        Queue::assertPushed(ProcessTaskJob::class, 3);

        // الاستئناف يرسل ما ينتظر
        $this->assertTrue($runner->resume($this->run));
        $this->assertSame('running', $this->run->fresh()->status);
        $this->assertSame(['done', 'queued', 'queued'], $this->statuses());
        Queue::assertPushed(ProcessTaskJob::class, 5);
    }

    public function test_retry_keeps_a_paused_run_paused_and_cancel_still_works(): void
    {
        $runner = app(BatchRunner::class);
        $this->run->tasks()->orderBy('id')->first()->update(['status' => 'failed', 'error' => 'x']);
        $runner->pause($this->run);

        $runner->retry($this->run->fresh());
        $this->assertSame('paused', $this->run->fresh()->status);
        Queue::assertNothingPushed();

        $this->assertFalse($runner->pause($this->run->fresh())); // موقوفة أصلًا
        $runner->cancel($this->run->fresh());
        $this->assertSame(['cancelled', 'cancelled', 'cancelled'], $this->statuses());
        $this->assertFalse($runner->resume($this->run->fresh()));
    }

    public function test_pause_and_resume_from_the_run_page(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Spatie\Permission\Models\Permission::findOrCreate('books.manage', 'web');
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin)->withoutVite();
        $args = ['pausebook', $this->run->id];

        $this->postJson(route('book-batch.pause', $args))->assertOk();
        $this->postJson(route('book-batch.pause', $args))->assertUnprocessable();
        $this->getJson(route('book-batch.status', $args))->assertJsonPath('status', 'paused');
        $this->get(route('book-batch.run', $args))->assertOk()->assertSee(__('Resume'));
        $this->get(route('processing-queue'))->assertOk()->assertSee(__('Paused'));

        $this->postJson(route('book-batch.resume', $args))->assertOk();
        $this->assertSame('running', $this->run->fresh()->status);
        $this->postJson(route('book-batch.resume', $args))->assertUnprocessable();
    }
}
