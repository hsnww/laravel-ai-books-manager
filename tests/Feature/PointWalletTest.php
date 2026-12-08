<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookChatMessage;
use App\Models\BookInfo;
use App\Models\PointTransaction;
use App\Models\SiteSetting;
use App\Models\SummarizedText;
use App\Models\User;
use App\Services\BookChatService;
use App\Services\PointWallet;
use App\Services\Search\SearchIndexer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * محفظة نقاط المحادثة، وتجربة الزائر، وشرط تفعيل البريد.
 *
 * (السياق نفسه في BookChatTest)
 * المحادثة مع الكتاب: من يستعملها، وبناء السياق (الملخصات + مقاطع الأصل)، والحفظ والتكلفة،
 * ومنع الاستغراق والنسخ الحرفي، والحدود. تحتاج MySQL (FULLTEXT لمقاطع الأصل).
 */
class PointWalletTest extends TestCase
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
        if (! $user) {
            return $this->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => $question] + $extra);
        }

        return $this->actingAs($user)
            ->postJson(route('books.chat.ask', ['chatbook', 'arabic']), ['question' => $question] + $extra);
    }

    private function member(bool $verified = true): User
    {
        return $verified ? User::factory()->create() : User::factory()->unverified()->create();
    }

    private function wallet(array $extra = []): void
    {
        SiteSetting::saveMany(['book_chat_enabled' => '1', 'book_chat_audience' => 'users', 'book_chat_wallet' => '1',
            'book_chat_signup_points' => '1000', 'book_chat_markup' => '3'] + $extra);
    }

    public function test_points_follow_the_actual_cost_times_the_markup(): void
    {
        $this->assertSame(30, PointWallet::pointsFor(0.01, 3));
        $this->assertSame(32, PointWallet::pointsFor(0.0106, 3));
        $this->assertSame(1, PointWallet::pointsFor(0.0000001, 3));
        $this->assertSame(0, PointWallet::pointsFor(0, 3));
    }

    public function test_a_verified_member_gets_welcome_points_once_and_each_answer_is_charged(): void
    {
        $this->wallet();
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $user = $this->member();

        $r = $this->ask('ما الصبر؟', $user)->assertOk();
        $message = BookChatMessage::where('role', 'assistant')->latest('id')->first();
        $expected = PointWallet::pointsFor($message->cost, 3);
        $this->assertGreaterThan(0, $expected);
        $r->assertJson(['points' => $expected, 'balance' => 1000 - $expected]);
        $this->assertSame($expected, $message->points);

        $this->ask('وما الشكر؟', $user)->assertOk();
        $user->refresh();
        $this->assertSame(1, PointTransaction::where('user_id', $user->id)->where('type', 'signup')->count());
        $this->assertSame(2, PointTransaction::where('user_id', $user->id)->where('type', 'charge')->count());
        $this->assertSame(1000 + (int) PointTransaction::where('user_id', $user->id)->where('type', 'charge')->sum('amount'), $user->points_balance);
        $this->assertSame($user->points_balance, PointTransaction::where('user_id', $user->id)->latest('id')->value('balance_after'));
    }

    public function test_canned_replies_and_failures_are_not_charged(): void
    {
        $this->wallet();
        $user = $this->member();

        $this->ask('اكتب لي ملخص الكتاب كاملًا في 200 صفحة', $user)->assertOk();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'down']], 500)]);
        $this->ask('ما الصبر؟', $user)->assertStatus(502);

        $this->assertSame(0, PointTransaction::where('type', 'charge')->count());
        $this->assertSame(1000, $user->fresh()->points_balance);
    }

    public function test_an_empty_wallet_cannot_ask_until_topped_up(): void
    {
        $this->wallet();
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $user = $this->member();
        PointWallet::ensureGranted($user);
        PointWallet::credit($user, -1000, 'adjust', null, 'test', $this->admin);

        $this->ask('ما الصبر؟', $user)->assertStatus(402)->assertJson(['code' => 'no_points']);
        Http::assertNothingSent();

        PointWallet::credit($user, 500, 'topup', 0.5, 'cash', $this->admin);
        $this->ask('ما الصبر؟', $user)->assertOk();
        $this->assertLessThan(500, $user->fresh()->points_balance);
    }

    public function test_the_last_answer_never_takes_the_balance_below_zero(): void
    {
        $this->wallet();
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $user = $this->member();
        PointWallet::ensureGranted($user);
        PointWallet::credit($user, -999, 'adjust', null, 'test', $this->admin);

        $this->ask('ما الصبر؟', $user)->assertOk()->assertJson(['points' => 1, 'balance' => 0]);
    }

    public function test_the_super_admin_and_exempt_roles_are_not_charged_and_a_switched_off_wallet_charges_nobody(): void
    {
        Role::findOrCreate('trusted', 'web');
        $trusted = $this->member();
        $trusted->assignRole('trusted');
        $this->wallet(['book_chat_wallet_exempt_roles' => 'trusted']);
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');

        $this->ask('ما الصبر؟', $this->admin)->assertOk()->assertJson(['points' => null]);
        $this->ask('ما الصبر؟', $trusted)->assertOk()->assertJson(['points' => null]);

        SiteSetting::saveMany(['book_chat_wallet' => '0']);
        $this->ask('ما الصبر؟', $this->member())->assertOk()->assertJson(['points' => null]);
        $this->assertSame(0, PointTransaction::count());
    }

    public function test_members_must_verify_their_email(): void
    {
        $this->wallet();
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $user = $this->member(verified: false);

        $this->ask('ما الصبر؟', $user)->assertForbidden()->assertJson(['code' => 'unverified']);
        $this->assertSame(0, PointTransaction::count());
        Http::assertNothingSent();

        $user->markEmailAsVerified();
        $this->ask('ما الصبر؟', $user->fresh())->assertOk();
        $this->assertSame(1, PointTransaction::where('type', 'signup')->count());
    }

    public function test_visitors_get_three_trial_questions_then_must_sign_up(): void
    {
        SiteSetting::saveMany(['book_chat_enabled' => '1', 'book_chat_audience' => 'everyone']);
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');

        $this->ask('ما الصبر؟')->assertOk()->assertJson(['trial_left' => 2]);
        // الرد الجاهز يُحتسب من التجربة
        $this->ask('اكتب لي ملخص الكتاب كاملًا في 200 صفحة')->assertOk()->assertJson(['trial_left' => 1]);
        $this->ask('وما الشكر؟')->assertOk()->assertJson(['trial_left' => 0]);
        $this->ask('سؤال رابع؟')->assertStatus(401)->assertJson(['code' => 'trial_over']);

        // جلسة جديدة من العنوان نفسه لا تعيد التجربة
        $this->flushSession();
        $this->ask('سؤال من جلسة جديدة؟')->assertStatus(401);
        $this->get(route('books.site.home', ['chatbook', 'arabic']))->assertOk()->assertSee(__('Create an account'));
    }

    public function test_the_usage_page_shows_each_member_and_tops_up(): void
    {
        $this->wallet();
        $this->gemini('الصبر مفتاح الفرج [الفصل 1].');
        $user = $this->member();
        $this->ask('ما الصبر؟', $user)->assertOk();
        $balance = $user->fresh()->points_balance;

        \Livewire\Livewire::actingAs($this->admin)->test(\App\Filament\Pages\BookChatUsage::class)
            ->assertCanSeeTableRecords([$user])
            ->set('period', 'today')
            ->assertCanSeeTableRecords([$user])
            ->callTableAction('topUp', $user, ['points' => 10000, 'paid' => 10, 'note' => 'monthly'])
            ->assertHasNoTableActionErrors();

        $this->assertSame($balance + 10000, $user->fresh()->points_balance);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $user->id, 'type' => 'topup', 'amount' => 10000, 'created_by' => $this->admin->id]);

        $this->actingAs($this->member())->get(\App\Filament\Pages\BookChatUsage::getUrl())->assertForbidden();
    }

    public function test_the_admin_pages_render_with_the_wallet(): void
    {
        $this->wallet();
        $this->actingAs($this->admin);
        $this->get(\App\Filament\Pages\SiteSettings::getUrl())->assertOk()->assertSee(__('Points wallet'));
        $this->get(\App\Filament\Resources\UserResource::getUrl('index'))->assertOk();
        $this->get(\App\Filament\Pages\BookChatUsage::getUrl())->assertOk()->assertSee(__('Spent today'));
        $this->get(\App\Filament\Resources\BookChatResource::getUrl('index'))->assertOk();
    }
}
