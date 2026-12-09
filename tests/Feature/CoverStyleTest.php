<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCover;
use App\Models\BookInfo;
use App\Models\User;
use App\Services\Covers\CoverRenderer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** مظهر الغلاف الذي يختاره المدير: لون الخلفية، وخط العنوان والوصف وحجمهما، وشكل الإطار وسمكه وبعده */
class CoverStyleTest extends TestCase
{
    use DatabaseTruncation;

    private array $design = [
        'title' => 'درء تعارض العقل والنقل', 'subtitle' => 'موافقة صحيح المنقول', 'author' => 'ابن تيمية', 'part' => '', 'tagline' => '', 'category' => 'عقيدة',
        'palette' => ['background' => '#1e3a5f', 'background2' => '#10243f', 'accent' => '#d4a24c', 'panel' => '#f5efe0', 'text' => '#f8f4ea'],
        'pattern' => 'geometric', 'layout' => 'frame',
    ];

    public function test_without_a_style_the_cover_is_drawn_as_before(): void
    {
        $svg = app(CoverRenderer::class)->svg($this->design);

        $this->assertStringContainsString('stop-color="#1e3a5f"', $svg);
        $this->assertStringContainsString('font-family="&quot;Amiri&quot;', $svg);
        $this->assertStringContainsString('<rect x="18" y="18" width="364" height="564" fill="none"', $svg); // الإطار المزدوج الافتراضي
    }

    public function test_the_chosen_background_fonts_and_frame_are_drawn(): void
    {
        $svg = app(CoverRenderer::class)->svg($this->design + ['style' => [
            'background' => '#6B1D2A', 'title_font' => 'arefruqaa', 'body_font' => 'tajawal', 'body_size' => 115,
            'frame' => 'rounded', 'frame_width' => 4, 'frame_inset' => 30,
        ]]);

        $this->assertStringContainsString('stop-color="#6b1d2a"', $svg);
        $this->assertStringNotContainsString('stop-color="#1e3a5f"', $svg);
        $this->assertStringContainsString('font-family="&quot;Aref Ruqaa&quot;', $svg);
        $this->assertStringContainsString('font-family="&quot;Tajawal&quot;', $svg);
        $this->assertStringContainsString('<rect x="32.0" y="32.0" width="336.0" height="536.0" rx="20.0" fill="none" stroke="#d4a24c" stroke-width="4.0"/>', $svg);
        $this->assertStringNotContainsString('<rect x="18" y="18" width="364" height="564"', $svg);
    }

    public function test_a_latin_only_font_is_ignored_on_an_arabic_cover_and_no_frame_means_none(): void
    {
        $svg = app(CoverRenderer::class)->svg($this->design + ['style' => ['title_font' => 'playfair', 'frame' => 'none']]);

        $this->assertStringNotContainsString('Playfair', $svg);
        $this->assertStringContainsString('font-family="&quot;Amiri&quot;', $svg);
        $this->assertStringNotContainsString('<rect x="18" y="18"', $svg); // لا الإطار الافتراضي
        $this->assertStringNotContainsString('<rect x="19.0"', $svg);        // ولا إطار مخصص
    }

    public function test_bad_style_values_fall_back_to_automatic(): void
    {
        $style = CoverRenderer::normalizeStyle(['background' => 'red', 'title_font' => 'comic', 'title_size' => 500, 'frame' => 'star', 'frame_width' => 0]);

        $this->assertSame(['background' => null, 'title_font' => null, 'title_size' => 72, 'body_font' => null, 'body_size' => null,
            'frame' => 'auto', 'frame_width' => 2, 'frame_inset' => 18], $style);
    }

    public function test_the_cover_page_designs_with_a_style_and_restyles_an_existing_cover_for_free(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $this->mock(CoverRenderer::class, fn ($m) => $m->shouldReceive('png')->andReturnUsing(function (array $design, string $path) {
            @mkdir(dirname($path), 0777, true);
            file_put_contents($path, 'png');
        }));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $book = Book::create(['book_identify' => 'stylebook', 'book_language' => 'Arabic']);
        BookInfo::create(['book_id' => $book->id, 'title' => 'كتاب', 'author' => 'مؤلف', 'language' => 'Arabic']);

        $this->actingAs($admin)->get(route('book-covers.show', 'stylebook'))->assertOk()->assertSee(__('Appearance (optional)'))->assertSee('fonts.googleapis.com/css2?family=Amiri', false);

        $id = $this->actingAs($admin)->postJson(route('book-covers.store', 'stylebook'), [
            'language' => 'Arabic', 'source' => 'free', 'style' => ['background' => '#1f4d3a', 'title_font' => 'cairo', 'frame' => 'corners'],
        ])->assertOk()->assertJsonPath('cover.style.title_font', 'cairo')->json('cover.id');
        $this->assertSame('#1f4d3a', BookCover::find($id)->design['style']['background']);

        $this->actingAs($admin)->patchJson(route('book-covers.restyle', ['stylebook', $id]), ['style' => ['frame' => 'double', 'frame_width' => 4]])
            ->assertOk()->assertJsonPath('cover.style.frame', 'double')->assertJsonPath('cover.style.background', null);
        $cover = BookCover::find($id);
        $this->assertSame(['double', 4, 'free'], [$cover->design['style']['frame'], $cover->design['style']['frame_width'], $cover->source]);
        $this->assertSame('كتاب', $cover->design['title']);

        $this->actingAs($admin)->patchJson(route('book-covers.restyle', ['stylebook', $id]), ['style' => ['title_font' => 'comic']])->assertUnprocessable();
    }
}
