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

    public function test_contents_pages_are_skipped_with_their_translations(): void
    {
        \Illuminate\Support\Facades\Storage::fake('books');
        $book = \App\Models\Book::create(['book_identify' => 'tocbook', 'book_language' => 'ar']);
        $entries = implode("\n", array_map(fn ($i) => "الفصل {$i}: عنوان طويل بعض الشيء للفصل ........ " . ($i * 7), range(1, 40)));
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/tocbook/0001_فصل.txt', str_repeat('نص الفصل. ', 100));
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/tocbook/0036_الفهرس.txt', $entries);
        // بلا اسم يدل عليه: يُعرف من أسطره المنتهية بأرقام الصفحات
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/tocbook/0037_ملحق.txt', $entries);

        $run = app(BatchPlanner::class)->create($book, ['types' => ['summarize'], 'primary_language' => 'Arabic',
            'languages' => ['Arabic', 'English'], 'files' => null, 'skip_existing' => true, 'provider' => 'local'], null);

        foreach (['0036_الفهرس.txt', '0037_ملحق.txt'] as $file) {
            $tasks = $run->tasks()->where('original_file', $file)->get();
            $this->assertCount(2, $tasks);
            $this->assertSame(['skipped'], $tasks->pluck('status')->unique()->values()->all());
            $this->assertSame(__('Table of contents or index: nothing to summarize'), $tasks->first()->error);
        }
        $this->assertSame(['pending'], $run->tasks()->where('original_file', '0001_فصل.txt')->pluck('status')->unique()->values()->all());

        $this->assertTrue(BatchPlanner::isContentsPage('0002_Table of Contents.txt', 'x'));
        $this->assertFalse(BatchPlanner::isContentsPage('0002_فهم الذات.txt', str_repeat("سطر من نص عادي بلا أرقام.\n", 20)));
    }

    public function test_short_front_matter_pages_are_skipped(): void
    {
        // صفحة غلاف من 400 حرف في أول الكتاب: كان النموذج يعتذر عنها فتفشل مع ترجماتها
        \Illuminate\Support\Facades\Storage::fake('books');
        $book = \App\Models\Book::create(['book_identify' => 'coverbook', 'book_language' => 'en']);
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/coverbook/0001_BUILT_TO_LAST.txt', str_repeat('Cover text ', 40));
        \Illuminate\Support\Facades\Storage::disk('books')->put('extracted_texts/coverbook/0005_Short_Chapter.txt', str_repeat('Chapter text ', 40));

        $run = app(BatchPlanner::class)->create($book, ['types' => ['summarize'], 'primary_language' => 'English',
            'languages' => ['English', 'Arabic'], 'files' => null, 'skip_existing' => true, 'provider' => 'local'], null);

        $this->assertSame(['skipped'], $run->tasks()->where('original_file', '0001_BUILT_TO_LAST.txt')->pluck('status')->unique()->values()->all());
        // الحد الأعلى لأول الكتاب فقط
        $this->assertSame(['pending'], $run->tasks()->where('original_file', '0005_Short_Chapter.txt')->where('language', 'English')->pluck('status')->all());
        $this->assertSame([600, 300], [BatchPlanner::minChars('0003_x.txt'), BatchPlanner::minChars('0004_x.txt')]);
    }

    public function test_a_chapter_longer_than_the_context_is_condensed_then_summarized(): void
    {
        \App\Models\Book::create(['book_identify' => 'hugebook', 'book_language' => 'ar']);
        $text = $this->longChapter(100); // أطول من سياق 16384 توكن
        $n = count(AiProcessorService::splitText($text, AiProcessorService::LOCAL_CONDENSE_CHARS));
        $this->assertGreaterThan(1, $n);
        $replies = Http::sequence();
        for ($i = 1; $i <= $n; $i++) {
            $replies->push($this->reply("خلاصة الجزء {$i} من الفصل."));
        }
        $replies->push($this->reply("العنوان: عنوان الفصل\n\nملخص الفصل كله."));
        Http::fake(['*' => $replies]);

        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();
        $result = $ai->runTask($text, 'summarize', 'Arabic', 'hugebook', 'f.txt');

        $this->assertTrue($result['success'], (string) $result['error']);
        $this->assertStringContainsString('ملخص الفصل كله', $ai->takeCaptured()[0]['text']);
        Http::assertSentCount($n + 1);
        $prompts = Http::recorded()->map(fn ($pair) => $pair[0]->data()['messages'][0]['content']);
        $this->assertStringContainsString("part 1/{$n}", $prompts[0]);
        $this->assertStringContainsString('فقرة 100:', $prompts[$n - 1]);
        // الملخص يُكتب من الخلاصات كلها بالترتيب، لا من أول الفصل
        $this->assertStringContainsString("خلاصة الجزء 1 من الفصل.\n\nخلاصة الجزء 2", $prompts[$n]);
        $this->assertStringContainsString("خلاصة الجزء {$n}", $prompts[$n]);
        $this->assertStringNotContainsString('فقرة 1:', $prompts[$n]);
    }

    public function test_translations_are_never_condensed(): void
    {
        \App\Models\Book::create(['book_identify' => 'hugebook', 'book_language' => 'ar']);
        Http::fake(['*' => Http::response($this->reply("Title: Chapter\n\nTranslated."))]);

        // الترجمة المكثفة ليست ترجمة: النص كله يُرسل كما هو
        app(AiProcessorService::class)->useProvider('local')->captureOnly()
            ->translateTask($this->longChapter(100), 'summarize', 'Arabic', 'English', 'hugebook', 'f.txt');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][0]['content'], 'فقرة 100:') && str_contains($r['messages'][0]['content'], 'فقرة 1:'));
    }

    /** فصل طويل من فقرات مرقمة (لمعرفة موضع كل فقرة بعد التقسيم) */
    private function longChapter(int $paragraphs = 40): string
    {
        // جمل مختلفة (لا تُعد تكرارًا)
        return implode("
", array_map(fn ($i) => "فقرة {$i}: " . implode(' ', array_map(
            fn ($j) => "الجملة {$j} من الفقرة {$i} تروي جانبًا آخر من أحداث الفصل.", range(1, 12))), range(1, $paragraphs)));
    }

    public function test_long_text_is_split_on_paragraphs_in_even_parts(): void
    {
        $text = $this->longChapter();
        $parts = AiProcessorService::splitText($text, 9000);

        $this->assertGreaterThan(1, count($parts));
        $this->assertLessThanOrEqual(9000, max(array_map('mb_strlen', $parts)));
        $this->assertSame($text, implode("
", $parts)); // لا شيء ضاع ولا انقسمت فقرة
        $this->assertSame([$short = "فقرة قصيرة
وأخرى"], AiProcessorService::splitText($short, 9000));

        // فقرة واحدة طويلة: تُقسم على حدود الجمل
        $paragraph = str_repeat('جملة كاملة تنتهي بنقطة. ', 1200);
        $pieces = AiProcessorService::splitText($paragraph, 9000);
        $this->assertGreaterThan(1, count($pieces));
        $this->assertTrue(collect($pieces)->every(fn ($p) => str_ends_with($p, '.')));
    }

    public function test_long_chapter_is_enhanced_part_by_part_and_joined(): void
    {
        \App\Models\Book::create(['book_identify' => 'longbook', 'book_language' => 'ar']);
        $text = $this->longChapter();
        $n = count(AiProcessorService::splitText($text, AiProcessorService::LOCAL_PART_CHARS));
        $replies = Http::sequence()->push($this->reply("العنوان: عنوان الفصل
الجزء الأول المحسّن"));
        for ($i = 2; $i <= $n; $i++) {
            $replies->push($this->reply("العنوان: عنوان مكرر
الجزء {$i} المحسّن")); // يكتب العنوان رغم التنبيه
        }
        Http::fake(['*' => $replies]);

        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();
        $result = $ai->runTask($text, 'enhance', 'Arabic', 'longbook', 'f.txt');

        $this->assertTrue($result['success'], (string) $result['error']);
        $saved = $ai->takeCaptured()[0]['text'];
        $this->assertStringStartsWith('العنوان: عنوان الفصل', $saved);
        $this->assertStringContainsString("الجزء {$n} المحسّن", $saved);
        $this->assertStringNotContainsString('عنوان مكرر', $saved);
        Http::assertSentCount($n);
        $prompts = Http::recorded()->map(fn ($pair) => $pair[0]->data());
        $this->assertStringContainsString("الجزء 1 من {$n}", $prompts[0]['messages'][0]['content']);
        $this->assertStringContainsString('فقرة 1:', $prompts[0]['messages'][0]['content']);
        $this->assertStringContainsString('لا تكتب سطر عنوان', $prompts[1]['messages'][0]['content']);
        $this->assertStringContainsString('فقرة 40:', $prompts[$n - 1]['messages'][0]['content']);
        $this->assertTrue($prompts->every(fn ($p) => $p['max_tokens'] < 8000)); // حد على قدر الجزء
    }

    public function test_a_looping_part_is_retried_with_a_repetition_penalty(): void
    {
        \App\Models\Book::create(['book_identify' => 'loopbook', 'book_language' => 'ar']);
        Http::fake(['*' => Http::sequence()
            ->push($this->reply('Title: Глава ' . str_repeat('вот что я сделаю: ', 60)))
            ->push($this->reply("Title: Глава

Переведённый текст главы."))]);

        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();
        $result = $ai->translateTask("Title: فصل

نص الفصل المحسن.", 'enhance', 'Arabic', 'Russian', 'loopbook', 'f.txt');

        $this->assertTrue($result['success'], (string) $result['error']);
        $this->assertStringContainsString('Переведённый', $ai->takeCaptured()[0]['text']);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]->data());
        $this->assertArrayNotHasKey('frequency_penalty', $requests[0]);
        $this->assertSame(0.4, $requests[1]['frequency_penalty']);
    }

    public function test_repeated_loops_and_overlong_chapters_fail_clearly(): void
    {
        \App\Models\Book::create(['book_identify' => 'loopbook', 'book_language' => 'ar']);
        Http::fake(['*' => Http::response($this->reply('نص', 100, 5000, 'length'))]);
        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();

        $looping = $ai->runTask('نص قصير يُحسَّن', 'enhance', 'Arabic', 'loopbook', 'f.txt');
        $this->assertFalse($looping['success']);
        $this->assertTrue($looping['retryable']);
        $this->assertStringContainsString('حلقة تكرار', $looping['error']);
        Http::assertSentCount(2);

        $huge = $ai->runTask($this->longChapter(200), 'enhance', 'Arabic', 'loopbook', 'f.txt');
        $this->assertStringContainsString('Gemini', $huge['error']);
        Http::assertSentCount(2); // لم يُرسل شيء
    }

    public function test_repetition_is_detected_without_flagging_normal_text(): void
    {
        $normal = $this->longChapter(5);
        $this->assertNull(AiProcessorService::repetition('مرحبا. مرحبا بك في الكتاب. ' . $normal, $normal));
        $this->assertNotNull(AiProcessorService::repetition(str_repeat('вот что я сделаю: ', 30), 'نص'));
        $sentence = 'Натуру же не допускают, натуру отвергают, на натуру не полагаются! ';
        // مقاطع أُعيدت: نسبة كبيرة من الجمل مكررة، أو جملة واحدة مرات كثيرة
        $this->assertNotNull(AiProcessorService::repetition($normal . "\n" . $normal, $normal));
        $this->assertNotNull(AiProcessorService::repetition($normal . str_repeat("\n{$sentence}Любимая фраза!", 9), $normal));
        // تكرار قليل طبيعي في الرواية، أو تكرار موجود في المدخل نفسه: لا يُعد حلقة
        $this->assertNull(AiProcessorService::repetition($normal . str_repeat("\n— вскрикнула Пульхерия Александровна громко и долго.", 4), $normal));
        $this->assertNull(AiProcessorService::repetition($normal . "\n" . $normal, $normal . "\n" . $normal));
        $this->assertNotNull(AiProcessorService::repetition(str_repeat('ب', 9000), str_repeat('ا', 3000)));
    }

    public function test_local_runs_are_free(): void
    {
        $this->assertSame(0.0, (float) BatchPlanner::cost('local', 1_000_000, 1_000_000));
    }

    public function test_local_model_designs_a_cover_as_constrained_json(): void
    {
        $design = ['title' => 'ثروة الأمم', 'subtitle' => '', 'author' => '', 'part' => '', 'tagline' => 'سطر', 'category' => 'اقتصاد',
            'palette' => ['background' => '#123456', 'background2' => '#234567', 'accent' => '#c9a227', 'panel' => '#f5f0e6', 'text' => '#ffffff'],
            'pattern' => 'geometric', 'layout' => 'frame'];
        Http::fake(['ollama.test:11434/*' => Http::response($this->reply("```json
" . json_encode($design, JSON_UNESCAPED_UNICODE) . "
```", 900, 200))]);

        $result = app(\App\Services\Covers\LocalCoverDesigner::class)
            ->design(['title' => 'The Wealth of Nations', 'author' => 'آدم سميث', 'subtitle' => null, 'summary' => 'عن الاقتصاد', 'book_language' => 'English'], 'Arabic', null, null);

        $this->assertSame('ثروة الأمم', $result['design']['title']);
        $this->assertSame('آدم سميث', $result['design']['author']); // تركه النموذج فارغًا: من بيانات الكتاب
        $this->assertSame([900, 200], [$result['input_tokens'], $result['output_tokens']]);
        Http::assertSent(fn (Request $r) => $r['response_format']['type'] === 'json_schema'
            && in_array('palette', $r['response_format']['json_schema']['schema']['required'], true));
    }

    public function test_cover_design_reports_unreadable_output(): void
    {
        Http::fake(['ollama.test:11434/*' => Http::response($this->reply('لا أستطيع'))]);

        $this->expectException(\RuntimeException::class);
        app(\App\Services\Covers\LocalCoverDesigner::class)->design(['title' => 'x', 'book_language' => 'Arabic'], 'Arabic', null, null);
    }
}
