<?php

namespace Tests\Feature;

use App\Services\AiProcessorService;
use App\Services\Batch\BatchPlanner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * المزوّد المحلي (Ollama / LM Studio بواجهة متوافقة مع OpenAI).
 */
class LocalAiProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.local_ai' => [
            'base_url' => 'http://ollama.test:11434/v1/', 'api_key' => null, 'model' => 'gemma-books', 'label' => 'Local',
            'timeout' => 60, 'max_tokens' => 8000, 'temperature' => 0.3, 'context' => 16384, 'tokens_per_second' => 60,
        ]]);
    }

    private function reply(string $text, int $in = 100, int $out = 50, string $finish = 'stop'): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => $finish]],
            'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out],
        ];
    }

    public function test_provider_appears_only_when_configured(): void
    {
        $this->assertArrayHasKey('local', app(AiProcessorService::class)->providers());

        config(['services.local_ai.base_url' => null]);
        $this->assertArrayNotHasKey('local', app(AiProcessorService::class)->providers());
    }

    public function test_sends_an_openai_style_request_and_returns_text_and_tokens(): void
    {
        Http::fake(['ollama.test:11434/*' => Http::response($this->reply("<think>x</think>\nTitle: عنوان\n\nنص", 120, 40))]);

        $result = app(AiProcessorService::class)->useProvider('local')->completeLight('لخص هذا');

        $this->assertTrue($result['success']);
        $this->assertSame("Title: عنوان\n\nنص", $result['text']);
        $this->assertSame([120, 40], [$result['input_tokens'], $result['output_tokens']]);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://ollama.test:11434/v1/chat/completions'
            && $r['model'] === 'gemma-books' && $r['reasoning_effort'] === 'none'
            && $r['messages'][0]['content'] === 'لخص هذا');
    }

    public function test_errors_and_truncation_are_reported(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['message' => 'model not found']], 404)
            // Ollama يرفض المدخل الأطول من السياق (الكتاب المدموج)
            ->push(['error' => ['message' => 'the prompt is longer than the context length currently available to the model']], 400)
            // المدخل ملأ السياق: قُص بصمت
            ->push($this->reply('نص', 16300, 80))
            ->push($this->reply('نص', 100, 8000, 'length'))
            ->push($this->reply('   '))]);
        $ai = app(AiProcessorService::class)->useProvider('local');

        $this->assertStringContainsString('gemma-books', $ai->complete('x')['error']);
        $this->assertStringContainsString('أطول من سياق النموذج المحلي', $ai->complete('x')['error']);
        $this->assertStringContainsString('أطول من سياق النموذج المحلي', $ai->complete('x')['error']);
        $this->assertStringContainsString('LOCAL_AI_MAX_TOKENS', $ai->complete('x')['error']);
        $this->assertStringContainsString('أي نص', $ai->complete('x')['error']);
    }

    public function test_unreachable_machine_is_retryable(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection refused'));

        \App\Models\Book::create(['book_identify' => 'localbook', 'book_language' => 'ar']);

        $result = app(AiProcessorService::class)->useProvider('local')->runTask('نص', 'summarize', 'Arabic', 'localbook', 'f.txt');

        $this->assertFalse($result['success']);
        $this->assertTrue($result['retryable']);
    }

    public function test_capture_mode_saves_nothing(): void
    {
        \App\Models\Book::create(['book_identify' => 'localbook', 'book_language' => 'ar']);
        $source = "Title: عنوان\n\nملخص";
        Http::fake(['*' => Http::sequence()
            ->push($this->reply($source))
            ->push($this->reply("Title: A title\n\nSummary"))]);
        $before = collect(\Illuminate\Support\Facades\DB::select('show tables'))->map(fn ($t) => array_values((array) $t)[0])
            ->mapWithKeys(fn ($t) => [$t => \Illuminate\Support\Facades\DB::table($t)->count()]);

        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();
        $this->assertTrue($ai->runTask('نص الفصل', 'summarize', 'Arabic', 'localbook', 'f.txt')['success']);
        $this->assertSame($source, $ai->takeCaptured()[0]['text']);
        $this->assertTrue($ai->translateTask($source, 'summarize', 'Arabic', 'English', 'localbook', 'f.txt')['success']);
        $this->assertSame('English', $ai->takeCaptured()[0]['language']);

        $after = $before->keys()->mapWithKeys(fn ($t) => [$t => \Illuminate\Support\Facades\DB::table($t)->count()]);
        $this->assertEquals($before->all(), $after->all());
    }

    public function test_compare_command_writes_a_report_and_no_outputs(): void
    {
        \Illuminate\Support\Facades\Storage::fake('books');
        \Illuminate\Support\Facades\Storage::fake('local');
        $book = \App\Models\Book::create(['book_identify' => 'cmpbook', 'book_language' => 'ar']);
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/cmpbook/0001_فصل.txt', 'نص الفصل الأول');
        \App\Models\SummarizedText::create(['book_id' => $book->id, 'original_file' => '0001_فصل.txt', 'title' => 'عنوان جيميناي', 'summarized_text' => 'ملخص جيميناي', 'target_language' => 'Arabic']);
        Http::fake(['*' => Http::sequence()
            ->push($this->reply("Title: عنوان محلي\n\nملخص محلي"))
            ->push($this->reply("Title: Local title\n\nLocal summary"))]);

        $this->artisan('ai:compare-local', ['book' => 'cmpbook', '--types' => 'summarize', '--languages' => 'English'])->assertSuccessful();

        $files = \Illuminate\Support\Facades\Storage::disk('local')->files('ai-compare');
        $this->assertCount(1, $files);
        $html = \Illuminate\Support\Facades\Storage::disk('local')->get($files[0]);
        $this->assertStringContainsString('ملخص محلي', $html);
        $this->assertStringContainsString('ملخص جيميناي', $html);
        $this->assertStringContainsString('Local summary', $html);
        $this->assertSame(1, \App\Models\SummarizedText::count());
    }

    public function test_refusals_and_untranslated_copies_are_not_saved(): void
    {
        \App\Models\Book::create(['book_identify' => 'localbook', 'book_language' => 'ar']);
        $source = "Title: عنوان\n\nنص";
        Http::fake(['*' => Http::sequence()
            // اعتذار بدل الملخص (حدث مع صفحة الغلاف)
            ->push($this->reply("بناءً على النص المقدم، يبدو أنك أرفقت بيانات غلاف الكتاب.\n\nيرجى تزويدي بالنص."))
            // الصيغة المطلوبة تمر، بالعربية أو بعنوان مترجم
            ->push($this->reply("العنوان: عنوان\nالملخص: نص"))
            ->push($this->reply("Titre : Un titre\n\nTexte"))
            // نسخ المدخل دون ترجمة
            ->push($this->reply($source))]);
        $ai = app(AiProcessorService::class)->useProvider('local');

        $refusal = $ai->runTask('بيانات الغلاف', 'summarize', 'Arabic', 'localbook', 'f.txt');
        $this->assertFalse($refusal['success']);
        $this->assertTrue($refusal['retryable']);
        $this->assertSame(0, \App\Models\SummarizedText::count());

        $this->assertTrue($ai->runTask('نص', 'summarize', 'Arabic', 'localbook', 'f.txt')['success']);
        $this->assertTrue($ai->translateTask($source, 'summarize', 'Arabic', 'French', 'localbook', 'f.txt')['success']);
        $this->assertFalse($ai->translateTask($source, 'summarize', 'Arabic', 'Urdu', 'localbook', 'f.txt')['success']);
    }

    public function test_chapters_without_text_are_skipped_with_their_translations(): void
    {
        \Illuminate\Support\Facades\Storage::fake('books');
        $book = \App\Models\Book::create(['book_identify' => 'shortbook', 'book_language' => 'ar']);
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/shortbook/0001_الغلاف.txt', "حي بن يقظان\nابن طفيل");
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/shortbook/0002_فصل.txt', str_repeat('نص الفصل. ', 100));

        $run = app(BatchPlanner::class)->create($book, ['types' => ['improve_format'], 'primary_language' => 'Arabic',
            'languages' => ['Arabic', 'English'], 'files' => null, 'skip_existing' => true, 'provider' => 'local'], null);

        $cover = $run->tasks()->where('original_file', '0001_الغلاف.txt')->get();
        $this->assertCount(2, $cover);
        $this->assertSame(['skipped'], $cover->pluck('status')->unique()->values()->all());
        $this->assertSame(__('No text to process (chapter too short)'), $cover->first()->error);
        $this->assertSame(['pending'], $run->tasks()->where('original_file', '0002_فصل.txt')->pluck('status')->unique()->values()->all());
    }

    public function test_local_runs_are_free(): void
    {
        $this->assertSame(0.0, (float) BatchPlanner::cost('local', 1_000_000, 1_000_000));
    }
}
