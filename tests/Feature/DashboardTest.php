<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** قائمة الكتب في لوحة التحكم: صفحات من 10 أو 15، وبحث بالعنوان أو المؤلف */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('books');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Spatie\Permission\Models\Permission::findOrCreate('books.manage', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('super_admin', 'web'));

        for ($i = 1; $i <= 17; $i++) {
            $book = Book::create(['book_identify' => "book{$i}", 'slug' => "book{$i}", 'book_language' => 'Arabic', 'is_published' => true]);
            $book->forceFill(['created_at' => now()->subMinutes(100 - $i)])->save();
            BookInfo::create(['book_id' => $book->id, 'title' => "عنوان رقم {$i}", 'author' => $i === 5 ? 'ابن خلدون' : 'مؤلف عام', 'language' => 'Arabic']);
        }
    }

    private function titles(\Illuminate\Testing\TestResponse $response): array
    {
        preg_match_all('/عنوان رقم (\d+)/u', $response->getContent(), $m);

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    public function test_books_are_paged_by_ten_or_fifteen(): void
    {
        $this->actingAs($this->admin);

        $first = $this->get(route('dashboard'))->assertOk();
        $this->assertCount(10, $this->titles($first));
        $this->assertSame(17, $this->titles($first)[0]); // الأحدث أولًا

        $this->assertCount(7, $this->titles($this->get(route('dashboard', ['page' => 2]))->assertOk()));
        $this->assertCount(15, $this->titles($this->get(route('dashboard', ['per_page' => 15]))->assertOk()));
        $this->assertCount(10, $this->titles($this->get(route('dashboard', ['per_page' => 500]))->assertOk())); // غير مسموح: الافتراضي
    }

    public function test_search_by_title_or_author(): void
    {
        $this->actingAs($this->admin);

        $this->assertSame([5], $this->titles($this->get(route('dashboard', ['q' => 'خلدون']))->assertOk()));
        $this->assertSame([12], $this->titles($this->get(route('dashboard', ['q' => 'رقم 12']))->assertOk()));
        $this->get(route('dashboard', ['q' => 'لا يوجد']))->assertOk()->assertSee(__('No books match ":q".', ['q' => 'لا يوجد']));

        // الصفحة الثانية تحفظ البحث في روابطها
        $this->get(route('dashboard', ['q' => 'مؤلف عام']))->assertOk()->assertSee('q=' . rawurlencode('مؤلف عام') . '&amp;page=2', false);
    }
}
