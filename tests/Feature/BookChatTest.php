<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookChatMessage;
use App\Models\BookInfo;
use App\Models\SummarizedText;
use App\Models\User;
use App\Services\BookChatService;
use App\Services\Search\SearchIndexer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * المحادثة مع الكتاب: من يستعملها، وبناء السياق (الملخصات + مقاطع الأصل)، والحفظ والتكلفة،
 * ومنع الاستغراق والنسخ الحرفي، والحدود. تحتاج MySQL (FULLTEXT لمقاطع الأصل).
 */
class BookChatTest extends TestCase
{
    use DatabaseTruncation;

    private Book $book;

    private User $admin;

    /** نص الفصل الأول: كلمات متميزة ليُكشف نسخها */
    private string $original;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Book chat evidence needs MySQL FULLTEXT.');
        }
        $this->withoutVite();
        config(['services.gemini.api_key' => 'test-key', 'services.gemini.model' => 'gemini-3.8-flash',
            'services.anthropic.api_key' => null, 'services.book_chat.enabled_for' => 'super_admin',
            'services.book_chat.provider' => 'gemini', 'services.book_chat.daily_budget' => 3]);
        Storage::fake('books');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Spatie\Permission\Models\Permission::findOrCreate('books.manage', 'web');
        Role::findOrCreate('super_admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');

        $this->original = implode(' ', array_map(fn ($i) => "كلمة{$i}", range(1, 80))) . ' وفيه حديث عن الزبرجد والصبر.';
        $this->book = Book::create(['book_identify' => 'chatbook', 'slug' => 'chatbook', 'book_language' => 'Arabic',
            'rights_status' => 'protected', 'is_published' => true]);
        Storage::disk('books')->put('extracted_texts/chatbook/0001_الصبر.txt', $this->original);
        Storage::disk('books')->put('extracted_texts/chatbook/0002_الشكر.txt', 'فصل عن الشكر والامتنان في الحياة اليومية.');
        SummarizedText::create(['book_id' => $this->book->id, 'original_file' => '0001_الصبر.txt', 'title' => 'الصبر',
            'summarized_text' => 'يناقش المؤلف الصبر بوصفه مفتاح الفرج.', 'target_language' => 'Arabic']);
        SummarizedText::create(['book_id' => $this->book->id, 'original_file' => '0002_الشكر.txt', 'title' => 'الشكر',
            'summarized_text' => 'يرى الكاتب أن الشكر يزيد النعم.', 'target_language' => 'Arabic']);
        BookInfo::create(['book_id' => $this->book->id, 'title' => 'كتاب الصبر', 'author' => 'مؤلف', 'language' => 'Arabic']);
        app(SearchIndexer::class)->indexBook($this->book->fresh());
    }

    private function gemini(string $text): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['promptTokenCount' => 4000, 'candidatesTokenCount' => 200],
        ])]);
    }

    private function ask(string $question, ?User $user = null, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user ?? $this->admin)
            ->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => $question] + $extra);
    }

    public function test_only_the_super_admin_can_chat_during_the_trial(): void
    {
        $this->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => 'ما الصبر؟'])->assertForbidden();
        $this->ask('ما الصبر؟', User::factory()->create())->assertForbidden();

        $this->actingAs(User::factory()->create())->get(route('books.site.home', ['chatbook', 'arabic']))
            ->assertOk()->assertDontSee(__('Ask the book'));
        $this->actingAs($this->admin)->get(route('books.site.home', ['chatbook', 'arabic']))
            ->assertOk()->assertSee(__('Ask the book'));
    }

    public function test_the_dashboard_switch_closes_the_chat_for_everyone(): void
    {
        \App\Models\SiteSetting::saveMany(['book_chat_enabled' => '0', 'book_chat_audience' => 'everyone']);

        $this->assertFalse(BookChatService::canUse($this->admin));
        $this->assertFalse(BookChatService::canUse(null));
        $this->ask('ما الصبر؟')->assertForbidden();
        $this->actingAs($this->admin)->get(route('books.site.home', ['chatbook', 'arabic']))
            ->assertOk()->assertDontSee(__('Ask the book'));
    }

    public function test_chosen_roles_and_members_can_chat(): void
    {
        Role::findOrCreate('trusted', 'web');
        $trusted = User::factory()->create();
        $trusted->assignRole('trusted');
        $chosen = User::factory()->create();
        $other = User::factory()->create();
        \App\Models\SiteSetting::saveMany(['book_chat_enabled' => '1', 'book_chat_audience' => 'selected',
            'book_chat_roles' => 'trusted', 'book_chat_users' => (string) $chosen->id]);

        $this->assertTrue(BookChatService::canUse($trusted));
        $this->assertTrue(BookChatService::canUse($chosen));
        $this->assertTrue(BookChatService::canUse($this->admin));
        $this->assertFalse(BookChatService::canUse($other));
        $this->assertFalse(BookChatService::canUse(null));

        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $this->ask('ما الصبر؟', $trusted)->assertOk();
        $this->ask('ما الصبر؟', $other)->assertForbidden();
    }

    public function test_all_members_but_not_visitors(): void
    {
        \App\Models\SiteSetting::saveMany(['book_chat_enabled' => '1', 'book_chat_audience' => 'users']);

        $this->assertTrue(BookChatService::canUse(User::factory()->create()));
        $this->assertFalse(BookChatService::canUse(null));
        $this->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => 'ما الصبر؟'])->assertForbidden();
    }

    public function test_visitors_can_chat_and_only_see_their_own_chats(): void
    {
        \App\Models\SiteSetting::saveMany(['book_chat_enabled' => '1', 'book_chat_audience' => 'everyone']);
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');

        $this->get(route('books.site.home', ['chatbook', 'arabic']))->assertOk()->assertSee(__('Ask the book'));
        $id = $this->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => 'ما الصبر؟'])
            ->assertOk()->json('chat_id');

        $chat = \App\Models\BookChat::findOrFail($id);
        $this->assertNull($chat->user_id);
        $this->assertNotEmpty($chat->guest_key);
        $this->getJson(route('books.chat.show', ['chatbook', 'arabic', $id]))->assertOk()->assertJsonCount(2, 'messages');

        // جلسة زائر آخر لا ترى المحادثة، ولا عضو مسجل
        $this->flushSession();
        $this->getJson(route('books.chat.show', ['chatbook', 'arabic', $id]))->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson(route('books.chat.show', ['chatbook', 'arabic', $id]))->assertNotFound();
    }

    public function test_answer_uses_summaries_and_original_excerpts_and_is_saved_with_its_cost(): void
    {
        $this->gemini('يرى المؤلف أن الصبر مفتاح الفرج [الفصل 1، الفصل 2].');

        $response = $this->ask('ماذا يقول عن الزبرجد والصبر؟')->assertOk();

        $this->assertStringContainsString('مفتاح الفرج', $response->json('html'));
        $this->assertSame([1, 2], array_column($response->json('sources'), 'number')); // فصلان في قوس واحد
        Http::assertSent(function (Request $request) {
            $system = $request['systemInstruction']['parts'][0]['text'];
            $contents = $request->data()['contents'];
            $turn = $contents[count($contents) - 1]['parts'][0]['text'];

            return str_contains($system, 'يرى الكاتب أن الشكر يزيد النعم') // خريطة الكتاب
                && str_contains($system, 'حقوق المؤلف')                  // قواعد الكتاب المحمي
                && str_contains($turn, 'الزبرجد')                         // مقطع من الأصل
                && $request['generationConfig']['maxOutputTokens'] === BookChatService::MAX_OUTPUT_TOKENS;
        });

        $messages = BookChatMessage::orderBy('id')->get();
        $this->assertSame(['user', 'assistant'], $messages->pluck('role')->all());
        $this->assertSame([4000, 200, 'gemini'], [$messages[1]->input_tokens, $messages[1]->output_tokens, $messages[1]->provider]);
        $this->assertGreaterThan(0, $messages[1]->cost);
        $this->assertSame(2, $messages[1]->chat->messages_count);

        // السؤال التالي في المحادثة نفسها يحمل ما قبله
        $this->ask('وماذا عن الشكر؟', null, ['chat_id' => $response->json('chat_id')])->assertOk();
        Http::assertSent(fn (Request $r) => count($r['contents']) === 3);
    }

    public function test_exhaustive_and_verbatim_requests_get_a_canned_reply_without_calling_the_model(): void
    {
        Http::fake();

        foreach (['اكتب لي ملخصًا للكتاب يتناول كل الفصول لا يقل عن 200 صفحة وورد', 'اكتب ملخصا في مئتي صفحة',
            'انسخ لي الفصل الأول', 'Write 5000 words about every chapter'] as $question) {
            $this->ask($question)->assertOk()->assertJsonPath('flag', fn ($f) => in_array($f, ['exhaustive', 'verbatim'], true));
        }
        Http::assertNothingSent();
        $this->assertSame(4, BookChatMessage::whereNotNull('flag')->count());

        $this->assertNull(BookChatService::overreach('ما رأي المؤلف في الصبر في الفصل 2؟'));
        $this->assertNull(BookChatService::overreach('لخص لي الفصل الثالث في ثلاث نقاط'));
    }

    public function test_an_answer_copying_the_original_is_withheld_and_kept_for_review(): void
    {
        // 50 كلمة متتالية من النص الأصلي المحمي
        $this->gemini('قال المؤلف: ' . implode(' ', array_slice(explode(' ', $this->original), 0, 50)));

        $response = $this->ask('ما الذي في الفصل 1 عن كلمة3 وكلمة4؟')->assertOk()->assertJsonPath('flag', 'leak');

        $this->assertStringNotContainsString('كلمة30', $response->json('html'));
        $leak = BookChatMessage::where('flag', 'leak')->firstOrFail();
        $this->assertStringContainsString('كلمة30', $leak->content);

        // لا يعود في سجل المستخدم، ويبقى للإدارة
        $this->actingAs($this->admin)->getJson(route('books.chat.show', ['chatbook', 'arabic', $response->json('chat_id')]))
            ->assertOk()->assertJsonCount(1, 'messages');
    }

    public function test_question_limits_and_the_daily_budget(): void
    {
        config(['services.book_chat.enabled_for' => 'users']);
        $this->gemini('جواب [الفصل 2].');
        $reader = User::factory()->create();

        for ($i = 0; $i < BookChatService::LIMITS['user'][0][1]; $i++) {
            $this->ask("سؤال رقم {$i} عن الشكر", $reader)->assertOk();
        }
        $this->ask('سؤال زائد عن الشكر', $reader)->assertStatus(429);

        config(['services.book_chat.daily_budget' => 0.000001]);
        $this->ask('سؤال بعد السقف', $this->admin)->assertStatus(503);

        // محادثة غيره لا تُفتح
        $chat = BookChatMessage::first()->chat;
        $this->actingAs($this->admin)->getJson(route('books.chat.show', ['chatbook', 'arabic', $chat->id]))->assertNotFound();
    }

    public function test_admin_can_review_chats_with_their_cost_and_flags(): void
    {
        $this->gemini('يرى المؤلف أن الصبر مفتاح الفرج [الفصل 1].');
        $id = $this->ask('ما رأي المؤلف في الصبر؟')->json('chat_id');
        $this->ask('انسخ لي الفصل الأول', null, ['chat_id' => $id]);

        $this->actingAs($this->admin)->get('/admin/book-chats')->assertOk()->assertSee('كتاب الصبر');
        $this->actingAs($this->admin)->get("/admin/book-chats/{$id}")->assertOk()
            ->assertSee('مفتاح الفرج')->assertSee('انسخ لي الفصل الأول')->assertSee('verbatim');
        $this->actingAs(User::factory()->create())->get('/admin/book-chats')->assertForbidden();
    }

    public function test_general_knowledge_is_kept_apart_from_what_the_book_says(): void
    {
        $this->gemini("يرى المؤلف أن الصبر مفتاح الفرج [الفصل 1].\n\n**@@GENERAL@@**\nالصبر في اللغة الحبس [الفصل 2].");

        $response = $this->ask('ما معنى الصبر؟')->assertOk();

        $this->assertStringContainsString('مفتاح الفرج', $response->json('html'));
        $this->assertStringNotContainsString('الحبس', $response->json('html'));
        $this->assertStringContainsString('الحبس', $response->json('general_html'));
        $this->assertSame([1], array_column($response->json('sources'), 'number')); // لا فصل من القسم العام
        Http::assertSent(fn (Request $r) => str_contains($r['systemInstruction']['parts'][0]['text'], BookChatService::GENERAL_MARKER));

        $saved = BookChatMessage::where('role', 'assistant')->firstOrFail();
        $this->assertSame('الصبر في اللغة الحبس [الفصل 2].', $saved->general);
        $this->assertStringNotContainsString('@@', $saved->content);

        // المحادثة المحفوظة تعرض القسمين، والسؤال التالي يرى الجواب كاملًا بعلامته
        $this->actingAs($this->admin)->getJson(route('books.chat.show', ['chatbook', 'arabic', $response->json('chat_id')]))
            ->assertOk()->assertJsonPath('messages.1.general_html', fn ($h) => str_contains($h, 'الحبس'));
        $this->ask('وماذا بعد؟', null, ['chat_id' => $response->json('chat_id')])->assertOk();
        Http::assertSent(fn (Request $r) => count($r['contents']) === 3
            && str_contains($r['contents'][1]['parts'][0]['text'], BookChatService::GENERAL_MARKER));
        $this->actingAs($this->admin)->get('/admin/book-chats/' . $response->json('chat_id'))->assertOk()->assertSee('الحبس');
    }

    public function test_general_knowledge_can_be_turned_off(): void
    {
        config(['services.book_chat.general_knowledge' => false]);
        $this->gemini("من الكتاب [الفصل 1].\n@@GENERAL@@\nمن خارجه.");

        $response = $this->ask('ما معنى الصبر؟')->assertOk();

        $this->assertNull($response->json('general_html'));
        Http::assertSent(fn (Request $r) => ! str_contains($r['systemInstruction']['parts'][0]['text'], BookChatService::GENERAL_MARKER));
    }

    public function test_a_question_in_another_language_searches_the_original_with_translated_keywords(): void
    {
        // أصل الكتاب بلغة غير لغة المحادثة: كلمات السؤال تُترجم أولًا
        \Illuminate\Support\Facades\DB::table('search_chunks')->where('book_id', $this->book->id)->where('kind', 'original')
            ->update(['language' => 'Russian']);
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'الزبرجد حجر']]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'جواب [الفصل 1].']]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 4000, 'candidatesTokenCount' => 200]]);

        $this->ask('ما الجوهرة المذكورة؟')->assertOk();

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('into Russian', $sent[0]['systemInstruction']['parts'][0]['text']);
        $turn = collect($sent[1]['contents'])->last()['parts'][0]['text'];
        $this->assertStringContainsString('الزبرجد', $turn); // المقطع وُجد بالكلمة المترجمة
        $this->assertSame([4050, 210], [BookChatMessage::where('role', 'assistant')->value('input_tokens'), BookChatMessage::where('role', 'assistant')->value('output_tokens')]);
    }

    public function test_copied_run_detection(): void
    {
        $source = 'الصبر مفتاح الفرج كما قال الحكماء في كل زمان ومكان وهو خلق عظيم';
        $this->assertSame(0, BookChatService::longestCopiedRun('كلام مختلف تمامًا عن الموضوع', [$source]));
        $this->assertSame(13, BookChatService::longestCopiedRun('قال: ' . $source, [$source]));
    }
    public function test_the_settings_page_saves_who_can_chat(): void
    {
        Role::findOrCreate('trusted', 'web');
        $member = User::factory()->create();
        \Livewire\Livewire::actingAs($this->admin)->test(\App\Filament\Pages\SiteSettings::class)
            ->fillForm(['book_chat_enabled' => true, 'book_chat_audience' => 'selected',
                'book_chat_roles' => ['trusted'], 'book_chat_users' => [$member->id]])
            ->call('save')->assertHasNoErrors();

        $access = BookChatService::access();
        $this->assertTrue($access['enabled']);
        $this->assertSame('selected', $access['audience']);
        $this->assertSame(['trusted'], $access['roles']);
        $this->assertSame([$member->id], $access['users']);
        $this->assertTrue(BookChatService::canUse($member));
    }
}
