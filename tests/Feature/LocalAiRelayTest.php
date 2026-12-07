<?php

namespace Tests\Feature;

use App\Jobs\ProcessTaskJob;
use App\Models\AiRelayRequest;
use App\Models\Book;
use App\Models\ProcessingRun;
use App\Services\AiProcessorService;
use App\Services\LocalAiRelay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * المرحّل: الإنتاج لا يصل إلى جهاز المعالجة، فالجهاز يسحب الطلبات ويعيد جواب Ollama كما هو.
 */
class LocalAiRelayTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'relay-secret-token-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.local_ai' => [
            'base_url' => null, 'relay_token' => self::TOKEN, 'relay_wait' => 5, 'api_key' => null, 'model' => 'gemma-books',
            'label' => 'Local', 'timeout' => 60, 'max_tokens' => 8000, 'temperature' => 0.3, 'context' => 16384, 'tokens_per_second' => 60,
        ]]);
    }

    private function machine(): array
    {
        return ['Authorization' => 'Bearer ' . self::TOKEN];
    }

    private function ollamaReply(string $text): string
    {
        return json_encode([
            'choices' => [['message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 120],
        ], JSON_UNESCAPED_UNICODE);
    }

    /** يحاكي جهاز المعالجة: أثناء انتظار الموقع يسحب الطلب ويرد عليه */
    private function fakeMachine(?callable $answer): void
    {
        $this->app->instance(LocalAiRelay::class, new class($answer) extends LocalAiRelay {
            public array $payloads = [];

            public function __construct(private $answer)
            {
            }

            protected function pause(AiRelayRequest $request): void
            {
                if (! $this->answer) {
                    usleep(200_000); // جهاز مطفأ

                    return;
                }
                if ($job = $this->claim()) {
                    $this->payloads[] = json_decode($job->payload, true);
                    [$status, $body] = ($this->answer)($job);
                    $this->submit($job->id, $status, $body, null);
                }
            }
        });
    }

    public function test_api_is_closed_without_a_token_and_rejects_wrong_ones(): void
    {
        $this->postJson('/api/ai-relay/claim', [], ['Authorization' => 'Bearer wrong'])->assertStatus(401);
        $this->postJson('/api/ai-relay/claim')->assertStatus(401);

        config(['services.local_ai.relay_token' => null]);
        $this->postJson('/api/ai-relay/claim', [], $this->machine())->assertStatus(404);
    }

    public function test_a_request_is_claimed_once_and_answered_raw(): void
    {
        $first = AiRelayRequest::create(['payload' => '{"model":"gemma-books","messages":[{"role":"user","content":"لخص"}]}']);
        AiRelayRequest::create(['payload' => '{"model":"gemma-books"}']);

        $claim = $this->call('POST', '/api/ai-relay/claim', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]);
        $claim->assertOk()->assertHeader('X-Relay-Id', (string) $first->id);
        $this->assertSame('لخص', json_decode($claim->getContent(), true)['messages'][0]['content']);

        // الطلب الثاني لجهاز آخر، ثم لا شيء
        $this->postJson('/api/ai-relay/claim', [], $this->machine())->assertOk()->assertHeader('X-Relay-Id', (string) ($first->id + 1));
        $this->postJson('/api/ai-relay/claim', [], $this->machine())->assertNoContent();

        $body = $this->ollamaReply('Title: عنوان');
        $this->call('POST', "/api/ai-relay/{$first->id}/result", [], [], [],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN, 'HTTP_X_OLLAMA_STATUS' => '200', 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertSame(['done', 200, $body], [$first->fresh()->status, $first->fresh()->http_status, $first->fresh()->response]);

        // لا جواب ثانٍ لطلب منتهٍ
        $this->call('POST', "/api/ai-relay/{$first->id}/result", [], [], [],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN, 'HTTP_X_OLLAMA_STATUS' => '200'], 'x')->assertStatus(409);
    }

    public function test_stale_claims_return_to_the_queue(): void
    {
        $job = AiRelayRequest::create(['payload' => '{}', 'status' => 'claimed', 'claimed_at' => now()->subMinutes(20)]);

        $this->assertSame($job->id, app(LocalAiRelay::class)->claim()?->id);
    }

    public function test_batch_task_runs_through_the_machine_and_saves_the_output(): void
    {
        Book::create(['book_identify' => 'relaybook', 'book_language' => 'ar']);
        $this->fakeMachine(fn () => [200, $this->ollamaReply("العنوان: عنوان الفصل\nالملخص: ملخص من الجهاز")]);

        $result = app(AiProcessorService::class)->useProvider('local')->runTask('نص الفصل', 'summarize', 'Arabic', 'relaybook', 'f.txt');

        $this->assertTrue($result['success'], (string) $result['error']);
        $this->assertSame([900, 120], [$result['input_tokens'], $result['output_tokens']]);
        $this->assertSame('gemma-books', app(LocalAiRelay::class)->payloads[0]['model']);
        $this->assertStringContainsString('ملخص من الجهاز', \App\Models\SummarizedText::first()->summarized_text);
    }

    public function test_ollama_errors_are_interpreted_as_in_direct_mode(): void
    {
        Book::create(['book_identify' => 'relaybook', 'book_language' => 'ar']);
        $this->fakeMachine(fn () => [400, json_encode(['error' => ['message' => 'the prompt is longer than the context length']])]);

        $result = app(AiProcessorService::class)->useProvider('local')->runTask('نص', 'summarize', 'Arabic', 'relaybook', 'f.txt');

        $this->assertFalse($result['success']);
        $this->assertFalse($result['retryable']);
        $this->assertStringContainsString('أطول من سياق النموذج المحلي', $result['error']);
    }

    public function test_offline_machine_times_out_as_retryable(): void
    {
        Book::create(['book_identify' => 'relaybook', 'book_language' => 'ar']);
        config(['services.local_ai.relay_wait' => 1]);
        $this->fakeMachine(null);

        $result = app(AiProcessorService::class)->useProvider('local')->runTask('نص', 'summarize', 'Arabic', 'relaybook', 'f.txt');

        $this->assertFalse($result['success']);
        $this->assertTrue($result['retryable']);
        $this->assertSame('expired', AiRelayRequest::first()->status);
    }

    public function test_tasks_wait_without_using_attempts_while_the_machine_is_offline(): void
    {
        Queue::fake();
        $book = Book::create(['book_identify' => 'relaybook', 'book_language' => 'ar']);
        $run = ProcessingRun::create(['book_id' => $book->id, 'provider' => 'local', 'types' => ['summarize'], 'primary_language' => 'Arabic',
            'languages' => [], 'skip_existing' => false, 'status' => 'running']);
        $task = $run->tasks()->create(['type' => 'summarize', 'language' => 'Arabic', 'input_kind' => 'chapter', 'original_file' => 'f.txt', 'status' => 'queued']);

        (new ProcessTaskJob($task->id))->handle(app(\App\Services\Batch\BatchRunner::class));

        $this->assertSame(['queued', 0], [$task->fresh()->status, (int) $task->fresh()->attempts]);
        Queue::assertPushedOn('ai-local', ProcessTaskJob::class);
        $this->assertSame(0, AiRelayRequest::count());
    }

    public function test_retries_stop_at_the_task_attempts_even_when_the_queue_message_is_new(): void
    {
        // رسالة جديدة في الطابور (عدّادها صفر) لمهمة استنفدت محاولاتها: كانت تُعاد بلا نهاية
        config(['services.local_ai.base_url' => 'http://ollama.test:11434/v1/']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(json_decode($this->ollamaReply('يرجى تزويدي بالنص.'), true))]);
        \Illuminate\Support\Facades\Storage::fake('books');
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/relaybook/f.txt', str_repeat('نص الغلاف. ', 40));
        $book = Book::create(['book_identify' => 'relaybook', 'book_language' => 'ar']);
        $run = ProcessingRun::create(['book_id' => $book->id, 'provider' => 'local', 'types' => ['summarize'], 'primary_language' => 'Arabic',
            'languages' => [], 'skip_existing' => false, 'status' => 'running']);
        $task = $run->tasks()->create(['type' => 'summarize', 'language' => 'Arabic', 'input_kind' => 'chapter', 'original_file' => 'f.txt',
            'status' => 'queued', 'attempts' => 5]);

        (new ProcessTaskJob($task->id))->handle(app(\App\Services\Batch\BatchRunner::class));

        $this->assertSame(['failed', 6], [$task->fresh()->status, (int) $task->fresh()->attempts]);
        $this->assertStringContainsString('لا سطر عنوان', $task->fresh()->error);

        // الإعادة اليدوية تبدأ محاولات جديدة كاملة
        Queue::fake();
        app(\App\Services\Batch\BatchRunner::class)->retry($run->fresh());
        $this->assertSame(['queued', 0], [$task->fresh()->status, (int) $task->fresh()->attempts]);
    }

    public function test_relay_provider_is_batch_only_and_reports_the_machine_status(): void
    {
        $ai = app(AiProcessorService::class);
        $this->assertArrayNotHasKey('local', $ai->providers(interactive: true));
        $this->assertFalse($ai->providers()['local']['online']);

        $this->postJson('/api/ai-relay/heartbeat', [], $this->machine())->assertOk()->assertJson(['pending' => 0]);
        $this->assertTrue($ai->providers()['local']['online']);
    }
}
