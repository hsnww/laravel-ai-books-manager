<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ProcessingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** طابور المعالجة: التشغيلات النشطة لكل الكتب، وما ينتظر حسب النوع واللغة */
class ProcessingQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        return $admin;
    }

    private function makeRun(Book $book, string $status, array $tasks): ProcessingRun
    {
        $run = ProcessingRun::create(['book_id' => $book->id, 'provider' => 'gemini', 'types' => ['summarize'], 'primary_language' => 'Arabic',
            'languages' => ['English'], 'skip_existing' => true, 'status' => $status, 'tasks_total' => count($tasks)]);
        foreach ($tasks as [$type, $language, $taskStatus]) {
            $run->tasks()->create(['type' => $type, 'language' => $language, 'input_kind' => 'chapter', 'original_file' => '0002_فصل_تجريبي.txt',
                'status' => $taskStatus, 'started_at' => $taskStatus === 'processing' ? now()->subMinutes(2) : null]);
        }

        return $run;
    }

    public function test_active_runs_show_what_is_waiting_by_book_type_and_language(): void
    {
        $active = Book::create(['book_identify' => 'queuebook', 'book_language' => 'ar']);
        $finished = Book::create(['book_identify' => 'donebook', 'book_language' => 'ar']);
        $this->makeRun($active, 'running', [
            ['summarize', 'Arabic', 'done'],
            ['summarize', 'Arabic', 'processing'],
            ['summarize', 'English', 'pending'],
            ['reading_guide', 'Arabic', 'queued'],
            ['reading_guide', 'English', 'queued'],
            ['summarize', 'Arabic', 'skipped'],
        ]);
        $this->makeRun($finished, 'done', [['summarize', 'Arabic', 'done']]);

        $page = $this->actingAs($this->admin())->get(route('processing-queue'))->assertOk();

        $page->assertSee('queuebook')->assertSee(__('Reading guide'))->assertSee('0002_فصل_تجريبي.txt');
        $page->assertSeeInOrder([__('Processing queue'), 'queuebook', '4', __('tasks left')]); // 2 في الطابور + 1 ينتظر مصدره + 1 الآن
        $page->assertSeeInOrder([__('Reading guide'), 'العربية 1', 'English 1']);
        $page->assertSeeInOrder([__('Finished in the last 24 hours'), 'donebook']);

        // الجزء الذي تعيد الصفحة جلبه
        $this->get(route('processing-queue', ['partial' => 1]))->assertOk()->assertDontSee('<html', false)->assertSee('queuebook');
    }

    public function test_empty_queue_and_access(): void
    {
        $this->get(route('processing-queue'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('processing-queue'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('processing-queue'))->assertOk()->assertSee(__('Nothing in the queue'));
    }
}
