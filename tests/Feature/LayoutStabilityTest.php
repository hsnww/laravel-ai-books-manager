<?php

namespace Tests\Feature;

use App\Models\Book;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * أصناف العرض الافتراضي تُكتب في HTML ولا تنتظر Alpine (كانت الصفحة تقفز عند تشغيله: CLS 0.4)،
 * واسم الموقع لا يتداخل مع أيقونات الرأس على الجوال.
 */
class LayoutStabilityTest extends TestCase
{
    private const COLUMNS = 'grid gap-4 grid-cols-1 sm:grid-cols-2';

    private function grid(string $default, bool $toggle): string
    {
        $cover = new class
        {
            public function webpUrl(): ?string
            {
                return null;
            }

            public function url(): string
            {
                return '/cover.png';
            }

            public function alt(): string
            {
                return 'cover';
            }
        };
        $card = (object) [
            'book' => new Book(['book_identify' => 'sample']), 'info' => null, 'cover' => $cover, 'ready' => false,
            'original_language' => null, 'direction' => 'rtl', 'url' => '/books/sample',
        ];

        return Blade::render(
            '<x-books-grid :default="$default" key="t" :toggle="$toggle">@foreach ([1] as $i)<x-book-card :card="$card" />@endforeach</x-books-grid>',
            compact('default', 'toggle', 'card')
        );
    }

    /** الأصناف كما يراها المتصفح قبل Alpine: خاصية class وحدها، لا :class ولا x-bind:class */
    private function staticClasses(string $html): string
    {
        preg_match_all('/(?<=\s)class="([^"]*)"/', $html, $m);

        return implode("\n", $m[1]);
    }

    public function test_default_grid_layout_does_not_wait_for_alpine(): void
    {
        foreach ([true, false] as $toggle) {
            $html = $this->grid('grid', $toggle);
            $classes = $this->staticClasses($html);

            $this->assertStringContainsString(self::COLUMNS, $classes);
            $this->assertStringContainsString('flex-col p-4', $classes);
            $this->assertStringContainsString('w-full max-w-[14rem]', $classes);
            $this->assertStringNotContainsString('flex-row', $classes);
            $this->assertMatchesRegularExpression('/<img[^>]*x-bind:class="\{/', $html);
        }
    }

    public function test_default_list_layout_does_not_wait_for_alpine(): void
    {
        $classes = $this->staticClasses($this->grid('list', true));

        $this->assertStringNotContainsString(self::COLUMNS, $classes);
        $this->assertStringContainsString('flex-row items-start gap-4 p-4', $classes);
        $this->assertStringContainsString('w-20 sm:w-24', $classes);
        $this->assertStringNotContainsString('w-full max-w-[14rem]', $classes);
    }

    public function test_second_part_of_the_site_name_can_be_hidden_on_mobile(): void
    {
        config(['site.name.ar' => 'نبراس | Nibras']);
        app()->setLocale('ar');
        $html = Blade::render('<x-site-logo />');

        $this->assertStringContainsString('نبراس<span class="site-logo-rest"> | Nibras</span>', $html);
        $this->assertStringContainsString('نبراس | Nibras', strip_tags($html));
        $this->assertStringContainsString('.site-header .site-logo-rest', file_get_contents(resource_path('css/app.css')));
    }
}
