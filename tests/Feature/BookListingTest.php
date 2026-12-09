<?php

namespace Tests\Feature;

use App\Filament\Resources\BookResource\Pages\ListBooks;
use App\Models\Book;
use App\Models\BookCover;
use App\Models\BookInfo;
use App\Models\BookSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * قوائم الكتب (الرئيسية والمكتبة):
 * - الكتاب الجديد لا يظهر قبل أن تكون له معلومات وغلاف،
 * - الكتاب متعدد الأجزاء ببطاقة واحدة (الجزء الأول، بأغلفة متراكبة) وروابط الأجزاء في صفحة كل جزء،
 * - الكتب المثبتة من الإدارة أعلى الصفحتين لكل الزوار.
 */
class BookListingTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('books');
    }

    private function book(string $id, string $title, bool $cover = true, bool $info = true, array $extra = []): Book
    {
        $book = Book::create($extra + ['book_identify' => $id, 'slug' => $id, 'book_language' => 'Arabic', 'rights_status' => 'protected', 'is_published' => true]);
        if ($info) {
            BookInfo::create(['book_id' => $book->id, 'title' => $title, 'author' => 'مؤلف', 'language' => 'Arabic']);
        }
        if ($cover) {
            BookCover::create(['book_id' => $book->id, 'language' => 'Arabic', 'design' => ['title' => $title], 'path' => "covers/{$id}.png", 'source' => 'free']);
        }

        return $book;
    }

    public function test_a_new_book_shows_only_after_it_has_information_and_a_cover(): void
    {
        $this->book('ready', 'كتاب جاهز');
        $this->book('nocover', 'كتاب بلا غلاف', cover: false);
        $this->book('noinfo', 'كتاب بلا معلومات', info: false);

        foreach ([route('home'), route('books.index')] as $url) {
            $this->get($url)->assertOk()->assertSee('كتاب جاهز')->assertDontSee('كتاب بلا غلاف')->assertDontSee('noinfo');
        }
        // رابطه المباشر يعمل
        $this->assertLessThan(400, $this->get(route('books.show', 'nocover'))->getStatusCode());
    }

    public function test_a_multi_volume_book_is_one_card_and_each_volume_links_to_the_others(): void
    {
        $series = BookSeries::create(['title' => 'درء تعارض العقل والنقل']);
        $v1 = $this->book('dar1', 'درء التعارض الجزء الأول', extra: ['series_id' => $series->id, 'volume_number' => 1]);
        $this->book('dar2', 'درء التعارض الجزء الثاني', extra: ['series_id' => $series->id, 'volume_number' => 2]);
        $this->book('dar3', 'درء التعارض الجزء الثالث', extra: ['series_id' => $series->id, 'volume_number' => 3]);
        $this->book('other', 'كتاب آخر');

        foreach ([route('home'), route('books.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('درء التعارض الجزء الأول')->assertDontSee('درء التعارض الجزء الثاني')
                ->assertSee(__(':n volumes', ['n' => 3]))->assertSee('covers/dar2.png')->assertSee('كتاب آخر');
        }
        // البحث يجد الجزء بعينه
        $this->get(route('books.index', ['q' => 'الجزء الثاني']))->assertOk()->assertSee('درء التعارض الجزء الثاني');

        $this->assertSame(['dar1', 'dar2', 'dar3'], $v1->volumes()->pluck('book_identify')->all());
        $this->assertSame(3, $v1->volumes()->count());
    }

    public function test_the_first_visible_volume_stands_for_the_book_when_volume_one_is_hidden(): void
    {
        $series = BookSeries::create(['title' => 'كتاب']);
        $this->book('s1', 'الجزء الأول', cover: false, extra: ['series_id' => $series->id, 'volume_number' => 1]);
        $this->book('s2', 'الجزء الثاني', extra: ['series_id' => $series->id, 'volume_number' => 2]);

        $this->get(route('home'))->assertOk()->assertSee('الجزء الثاني');
    }

    public function test_featured_books_show_first_for_every_visitor(): void
    {
        $this->book('plain', 'كتاب عادي');
        $this->book('star', 'كتاب مثبت', extra: ['featured_at' => now()]);
        $this->book('hiddenstar', 'كتاب مثبت مخفي', extra: ['featured_at' => now(), 'is_published' => false]);

        foreach ([route('home'), route('books.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString(__('Featured books'), $html);
            $this->assertStringNotContainsString('كتاب مثبت مخفي', $html);
            $this->assertLessThan(strpos($html, 'كتاب عادي'), strpos($html, 'كتاب مثبت'));
        }
        // لا يظهر قسم المثبتة عند البحث
        $this->get(route('books.index', ['q' => 'عادي']))->assertOk()->assertDontSee(__('Featured books'));
    }

    public function test_the_admin_links_books_as_volumes_in_title_order(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $books = collect([
            $this->book('p10', 'درء التعارض - الجزء العاشر'),
            $this->book('p2', 'درء التعارض - الجزء الثاني'),
            $this->book('p1', 'درء التعارض - الجزء الأول'),
        ]);

        Livewire::actingAs($admin)->test(ListBooks::class)
            ->callTableBulkAction('groupVolumes', $books, ['title' => 'درء تعارض العقل والنقل', 'order' => 'title'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(['p1' => 1, 'p2' => 2, 'p10' => 3], Book::whereNotNull('series_id')->pluck('volume_number', 'book_identify')->sortKeys()->sort()->all());
        $this->assertSame(1, BookSeries::count());

        Livewire::actingAs($admin)->test(ListBooks::class)->callTableBulkAction('feature', [$books[2]]);
        $this->assertNotNull($books[2]->fresh()->featured_at);
    }

    public function test_the_edit_form_features_a_book_and_sets_its_volume(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $book = $this->book('edit', 'كتاب للتعديل', extra: ['user_id' => $admin->id]);
        $series = BookSeries::create(['title' => 'سلسلة']);

        Livewire::actingAs($admin)->test(\App\Filament\Resources\BookResource\Pages\EditBook::class, ['record' => $book->getRouteKey()])
            ->assertFormSet(['featured' => false])
            ->fillForm(['featured' => true, 'series_id' => $series->id, 'volume_number' => 4])
            ->call('save')->assertHasNoFormErrors();

        $book->refresh();
        $this->assertNotNull($book->featured_at);
        $this->assertSame([$series->id, 4], [$book->series_id, $book->volume_number]);

        Livewire::actingAs($admin)->test(\App\Filament\Resources\BookResource\Pages\EditBook::class, ['record' => $book->getRouteKey()])
            ->assertFormSet(['featured' => true])
            ->fillForm(['featured' => false])->call('save')->assertHasNoFormErrors();
        $this->assertNull($book->fresh()->featured_at);
    }
}
