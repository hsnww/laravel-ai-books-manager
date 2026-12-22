<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\Category;
use App\Models\SummarizedText;
use App\Models\User;
use App\Services\Search\SearchIndexer;
use App\Support\SearchText;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * البحث في محتوى الكتب: التطبيع، وقواعد الرؤية (الحقوق والنشر والفصول المخفية)، ورفض
 * المدخلات، وحدود المعدل، والنطاق. يحتاج MySQL (FULLTEXT بمحلّل ngram):
 *
 *   DB_CONNECTION=mysql DB_DATABASE=books_test ... vendor/bin/phpunit tests/Feature/SearchTest.php
 */
class SearchTest extends TestCase
{
    // لا RefreshDatabase: فهرس FULLTEXT في InnoDB لا يرى الصفوف قبل اعتماد المعاملة (commit)
    use DatabaseTruncation;

    private Book $public;

    private Book $protected;

    private Book $hiddenBook;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Content search needs MySQL FULLTEXT (ngram).');
        }

        $this->withoutVite();
        // reCAPTCHA يُختبر وحده (test_guests_must_pass_recaptcha_when_enabled)
        config(['services.recaptcha.site_key' => null, 'services.recaptcha.secret_key' => null]);
        // متوقف افتراضيًا في الموقع؛ هذه الاختبارات للبحث حين يعمل
        config(['site.content_search' => true]);
        Storage::fake('books');
        // التفريغ (truncation) يمسح ما أنشأته migrations من صلاحيات
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('books.manage', 'web');
        Role::findOrCreate('super_admin', 'web');
        $this->uploader = User::factory()->create();

        // ملك عام: فصلان، والثاني مخفي (مقدمة محقق مثلًا)
        $this->public = $this->book('pubbook', 'public_domain', true, [
            '0001_الفصل_الأول.txt' => 'وبالكتاب نبدأ الحديث عن الْكِتَابُ المبين وأخبار المدرسة.',
            '0002_مقدمة_المحقق.txt' => 'نص المحقق الحديث فيه كلمة مرجان النادرة.',
        ], ['0001_الفصل_الأول.txt' => 'ملخص الفصل الأول عن الحكمة.', '0002_مقدمة_المحقق.txt' => 'ملخص المقدمة عن اللؤلؤ.']);
        $this->public->update(['hidden_chapters' => [2]]);

        // محمي: نصه الكامل لا يظهر إلا للمدير العام ورافعه، وملخصه للجميع
        $this->protected = $this->book('probook', 'protected', true, [
            '0001_فصل.txt' => 'نص محمي فيه كلمة زبرجد الفريدة.',
        ], ['0001_فصل.txt' => 'ملخص محمي فيه كلمة ياقوت.'], $this->uploader->id);

        // مخفي (غير منشور)
        $this->hiddenBook = $this->book('hidbook', 'public_domain', false, [
            '0001_فصل.txt' => 'كتاب مخفي فيه كلمة عقيق.',
        ], ['0001_فصل.txt' => 'ملخص عقيق.']);

        $indexer = app(SearchIndexer::class);
        foreach ([$this->public, $this->protected, $this->hiddenBook] as $book) {
            $indexer->indexBook($book->fresh());
        }
    }

    private function book(string $id, string $rights, bool $published, array $files, array $summaries, ?int $userId = null): Book
    {
        $book = Book::create([
            'book_identify' => $id, 'slug' => $id, 'book_language' => 'Arabic', 'user_id' => $userId,
            'rights_status' => $rights, 'is_published' => $published,
        ]);
        foreach ($files as $name => $text) {
            Storage::disk('books')->put("extracted_texts/{$id}/{$name}", $text);
        }
        foreach ($summaries as $file => $text) {
            SummarizedText::create(['book_id' => $book->id, 'original_file' => $file, 'title' => '', 'summarized_text' => $text, 'target_language' => 'Arabic']);
        }
        BookInfo::create(['book_id' => $book->id, 'title' => "كتاب {$id}", 'author' => 'مؤلف', 'language' => 'Arabic']);

        return $book;
    }

    private function search(array $params): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('search', $params));
    }

    public function test_disabled_content_search_sends_visitors_to_the_library_search(): void
    {
        config(['site.content_search' => false]);

        $this->get('/search?q=' . urlencode('ابن خلدون') . '&scope=all&category=history')
            ->assertRedirect(route('books.index', ['q' => 'ابن خلدون', 'category' => 'history']));
        $this->get('/search')->assertRedirect(route('books.index'));
        $this->assertSame(0, \App\Models\SearchLog::count());

        $this->get(route('books.index'))->assertOk()->assertDontSee(route('search'), false);
    }

    public function test_normalization_unifies_arabic_forms_and_strips_diacritics(): void
    {
        $this->assertSame('الكتاب', SearchText::normalize('الْكِتَابُ'));
        $this->assertSame('احمد', SearchText::normalize('أحمد'));
        $this->assertSame('مدرسه', SearchText::normalize('مدرسة'));
        $this->assertSame('مسووليه', SearchText::normalize('مسؤولية'));
        $this->assertSame('cafe', SearchText::normalize('Café'));
        $this->assertSame('еж', SearchText::normalize('Ёж'));
        $this->assertSame(['حي بن يقظان', 'فلسفه'], SearchText::terms('"حيّ بن يقظان" فلسفة'));

        // الكلمات المنفردة القصيرة تُهمل، والعبارة تبقيها
        $this->assertSame(['يقظان'], SearchText::terms('حي بن يقظان'));
        $this->assertNull(SearchText::rejection('حي بن يقظان', SearchText::terms('حي بن يقظان')));
        $this->assertSame('short', SearchText::rejection('في بن', SearchText::terms('في بن')));
        $this->assertSame('short', SearchText::rejection('"في بن"', SearchText::terms('"في بن"')));
    }

    public function test_common_words_are_left_out_of_the_index_query_unless_alone(): void
    {
        $terms = SearchText::terms('كتاب النقد الأدبي لمؤلف مؤلف');
        $this->assertSame(['النقد', 'الادبي', 'لمولف'], SearchText::indexTerms($terms));
        $this->assertSame('+"النقد" +"الادبي" +"لمولف"', SearchText::booleanQuery($terms));
        // وحدها: تبقى (البحث عن "كتاب" وحده مقصود)
        $this->assertSame(['كتاب'], SearchText::indexTerms(SearchText::terms('كتاب')));

        // وفي البحث: "كتاب" مع كلمة نادرة لا يشترط "كتاب"، والتظليل يبقى
        $this->search(['q' => 'كتاب مرجان', 'scope' => 'all'])->assertOk()->assertDontSee(__('The search took too long. Try more specific words.'));
    }

    public function test_index_searches_are_limited_site_wide_and_timeouts_are_remembered(): void
    {
        $this->actingAs(User::factory()->create());

        // كل الأماكن مشغولة: رسالة "مشغول" دون استعلام
        $locks = [\Cache::lock('search:slot:1', 60), \Cache::lock('search:slot:2', 60)];
        foreach ($locks as $lock) {
            $this->assertTrue($lock->get());
        }
        $this->search(['q' => 'الحكمة'])->assertStatus(503)->assertSee(__('The search is busy right now. Try again in a moment.'));
        $this->assertSame(1, \App\Models\SearchLog::where('rejected', 'busy')->count());
        foreach ($locks as $lock) {
            $lock->release();
        }

        // بعد التحرير يعمل، ويحرر مكانه بعد الانتهاء
        $this->search(['q' => 'الحكمة'])->assertOk();
        $this->assertTrue(\Cache::lock('search:slot:1', 60)->get());

        // بحث تجاوز الزمن: يُرفض فورًا في المرات التالية دون إرساله إلى MySQL
        $this->app->instance(\App\Services\Search\SearchService::class, \Mockery::mock(\App\Services\Search\SearchService::class, function ($m) {
            $m->shouldReceive('visibilityKey')->andReturn('public');
            $m->shouldReceive('candidates')->once()->andReturn(null);
        })->makePartial());
        \Cache::lock('search:slot:1')->forceRelease();
        $this->search(['q' => 'اللؤلؤ'])->assertStatus(503);
        $this->search(['q' => 'اللؤلؤ'])->assertStatus(503);
        $this->assertSame(2, \App\Models\SearchLog::where('rejected', 'timeout')->count());
    }

    public function test_result_cache_limit_error_shows_a_message_not_an_error_page(): void
    {
        $this->actingAs(User::factory()->create());
        // MySQL 188: النتائج الوسيطة تجاوزت ft_result_cache_limit (Machiavelli على الإنتاج 2026-12-22)
        $this->app->instance(\App\Services\Search\SearchService::class, \Mockery::mock(\App\Services\Search\SearchService::class, function ($m) {
            $m->shouldReceive('visibilityKey')->andReturn('public');
            // QueryException يأخذ errorInfo (ورمز MySQL فيه) من PDOException
            $pdo = new \PDOException('FTS query exceeds result cache limit');
            $pdo->errorInfo = ['HY000', 188, 'FTS query exceeds result cache limit'];
            $m->shouldReceive('candidates')->once()->andThrow(new \Illuminate\Database\QueryException('mysql', 'select 1', [], $pdo));
        })->makePartial());

        $this->search(['q' => 'Machiavelli'])->assertStatus(503)->assertSee(__('The search took too long. Try more specific words.'));
        $this->search(['q' => 'Machiavelli'])->assertStatus(503);
        $this->assertSame(2, \App\Models\SearchLog::where('rejected', 'timeout')->count());
    }

    public function test_arabic_search_matches_prefixed_and_vowelled_words(): void
    {
        $this->search(['q' => 'كتاب', 'scope' => 'book', 'book' => 'pubbook'])
            ->assertOk()
            ->assertSee('<mark>', false)
            ->assertSee('الفصل الأول');

        // الكلمة بتشكيل أو بالتاء المربوطة تطابق النص
        $this->search(['q' => 'المدرسة', 'scope' => 'book', 'book' => 'pubbook'])->assertOk()->assertSee('<mark>', false);
    }

    public function test_protected_full_text_is_never_shown_to_the_public(): void
    {
        $this->search(['q' => 'زبرجد'])->assertOk()->assertDontSee('زبرجد</mark>', false)->assertSee(__('No results. Try other words, or widen the search to all books.'));

        // الملخص منشور للجميع
        $this->search(['q' => 'ياقوت'])->assertOk()->assertSee('ياقوت</mark>', false);

        // رافع الكتاب والمدير العام يجدان النص الكامل
        $this->actingAs($this->uploader);
        $this->search(['q' => 'زبرجد'])->assertOk()->assertSee('زبرجد</mark>', false);

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin);
        $this->search(['q' => 'زبرجد'])->assertOk()->assertSee('زبرجد</mark>', false);
    }

    public function test_unpublished_books_and_hidden_chapters_are_hidden_from_the_public(): void
    {
        $this->search(['q' => 'عقيق'])->assertOk()->assertDontSee('عقيق</mark>', false);
        $this->search(['q' => 'مرجان'])->assertOk()->assertDontSee('مرجان</mark>', false);
        // ملخص الفصل المخفي منشور
        $this->search(['q' => 'اللؤلؤ'])->assertOk()->assertSee('اللؤلؤ</mark>', false);

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin);
        $this->search(['q' => 'عقيق'])->assertOk()->assertSee('عقيق</mark>', false);
        $this->search(['q' => 'مرجان'])->assertOk()->assertSee('مرجان</mark>', false);
    }

    public function test_short_or_malformed_queries_are_rejected(): void
    {
        foreach (['ال', 'a b', '+a -b *', '12345', 'ااااا', 'واحد اثنان ثلاثة اربعة خمسة ستة سبعة'] as $q) {
            $this->search(['q' => $q, 'scope' => 'book', 'book' => 'pubbook'])->assertStatus(422);
        }
        $this->assertSame(6, \App\Models\SearchLog::where('rejected', 'invalid')->count());

        // عوامل MySQL في المدخل تُحذف ولا تكسر الاستعلام
        $this->search(['q' => '+كتاب* (الحديث)', 'scope' => 'book', 'book' => 'pubbook'])->assertOk()->assertSee('<mark>', false);
    }

    public function test_guest_rate_limits(): void
    {
        $words = ['كتاب', 'الحديث', 'المبين', 'أخبار', 'المدرسة', 'الحكمة', 'ملخص'];
        foreach (array_slice($words, 0, 6) as $q) {
            $this->search(['q' => $q, 'scope' => 'book', 'book' => 'pubbook'])->assertOk();
        }
        $this->search(['q' => $words[6], 'scope' => 'book', 'book' => 'pubbook'])->assertStatus(429);
    }

    public function test_guest_search_of_all_books_has_a_tighter_limit(): void
    {
        foreach (['كتاب', 'الحديث', 'المبين'] as $q) {
            $this->search(['q' => $q])->assertOk();
        }
        $this->search(['q' => 'الحكمة'])->assertStatus(429);
    }

    public function test_repeating_the_same_query_is_limited(): void
    {
        $this->actingAs(User::factory()->create());
        for ($i = 0; $i < 10; $i++) {
            $this->search(['q' => 'كتاب'])->assertOk();
        }
        $this->search(['q' => 'كتاب'])->assertStatus(429);
        $this->assertSame(1, \App\Models\SearchLog::where('rejected', 'repeated')->count());
    }

    public function test_guests_must_pass_recaptcha_when_enabled(): void
    {
        config(['services.recaptcha.site_key' => 'site', 'services.recaptcha.secret_key' => 'secret']);
        \Illuminate\Support\Facades\Http::fake([
            'www.google.com/recaptcha/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'score' => 0.9, 'action' => 'search']),
        ]);

        // بلا رمز: لا نتائج، بل طلب تأكيد
        $this->search(['q' => 'ياقوت'])->assertOk()->assertSee(__('Press Search to confirm and show the results.'))->assertDontSee('ياقوت</mark>', false);

        // برمز صالح: يُحفظ التحقق في الجلسة ويُحوَّل إلى رابط بلا رمز، ثم تظهر النتائج
        $this->search(['q' => 'ياقوت', 'g-recaptcha-response' => 'token'])->assertRedirect(route('search', ['q' => 'ياقوت']));
        $this->search(['q' => 'ياقوت'])->assertOk()->assertSee('ياقوت</mark>', false);

        // المسجّل لا يحتاجه
        $this->flushSession();
        $this->actingAs($this->uploader);
        $this->search(['q' => 'ياقوت'])->assertOk()->assertSee('ياقوت</mark>', false);
    }

    public function test_scope_limits_results_to_a_category_or_a_book(): void
    {
        $category = Category::create(['slug' => 'test-cat', 'names' => ['ar' => 'اختبار', 'en' => 'Test'], 'sort' => 99]);
        $this->public->categories()->attach($category->id);

        // "ملخص" في الكتابين المنشورين
        $this->actingAs(User::factory()->create());
        $this->search(['q' => 'ملخص'])->assertOk()->assertSee('كتاب pubbook')->assertSee('كتاب probook');
        $this->search(['q' => 'ملخص', 'scope' => 'category', 'category' => 'test-cat'])->assertOk()
            ->assertSee('كتاب pubbook')->assertDontSee('كتاب probook');
        $this->search(['q' => 'ملخص', 'scope' => 'book', 'book' => 'probook'])->assertOk()
            ->assertSee('ياقوت')->assertDontSee('الحكمة');
    }

    public function test_reindexing_writes_only_what_changed(): void
    {
        $ids = fn () => \DB::table('search_chunks')->where('book_id', $this->public->id)->orderBy('id')->pluck('norm', 'id')->all();
        $before = $ids();
        $indexer = app(SearchIndexer::class);

        // لا تغيير: الصفوف نفسها بمعرّفاتها
        $this->assertSame(count($before), $indexer->indexBook($this->public->fresh()));
        $this->assertSame($before, $ids());

        // تغيّر ملخص واحد: يُستبدل صفه وحده، ويُحذف ما زال مصدره
        SummarizedText::where('book_id', $this->public->id)->where('original_file', '0001_الفصل_الأول.txt')
            ->update(['summarized_text' => 'ملخص جديد عن البلاغة.']);
        $indexer->indexBook($this->public->fresh());
        $after = $ids();
        $this->assertCount(count($before), $after);
        $this->assertCount(1, array_diff_key($after, $before));
        $this->assertStringContainsString('البلاغ', implode(' ', array_diff_key($after, $before)));
        $this->assertStringContainsString('الحكم', implode(' ', array_diff_key($before, $after)));

        // إظهار الفصل المخفي يغيّر قطعه (النص الأصلي) فقط
        $this->public->update(['hidden_chapters' => []]);
        $indexer->indexBook($this->public->fresh());
        $this->assertCount(1, array_diff_key($ids(), $after));
        $this->assertSame(0, \DB::table('search_chunks')->where('book_id', $this->public->id)->where('hidden', true)->count());
    }

    public function test_rebuilding_the_fulltext_index_keeps_rows_and_search(): void
    {
        $rows = \DB::table('search_chunks')->orderBy('id')->pluck('norm', 'id')->all();
        $this->artisan('search:rebuild-fulltext', ['--force' => true])->assertSuccessful();
        $this->assertSame($rows, \DB::table('search_chunks')->orderBy('id')->pluck('norm', 'id')->all());
        $this->actingAs(User::factory()->create());
        $this->search(['q' => 'ياقوت'])->assertOk()->assertSee('ياقوت</mark>', false);

        // أثناء البناء (الفهرس محذوف): اعتذار لا خطأ 500، ثم يكمل الأمر من حيث انقطع
        \DB::statement('ALTER TABLE search_chunks DROP INDEX search_chunks_norm_ft');
        $this->search(['q' => 'اللؤلؤ'])->assertStatus(503);
        $this->artisan('search:rebuild-fulltext', ['--force' => true])->assertSuccessful();
        $this->search(['q' => 'اللؤلؤ'])->assertOk()->assertSee('</mark>', false);
    }
}
