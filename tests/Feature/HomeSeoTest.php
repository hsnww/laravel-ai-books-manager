<?php

namespace Tests\Feature;

use App\Http\Controllers\SitemapController;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** وسوم الصفحة الرئيسية: لكل لغة رابط قانوني، وH1 واحد، وبيانات منظمة، وصورة مشاركة موجودة فعلًا. */
class HomeSeoTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        File::deleteDirectory(storage_path('app/sitemap'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/sitemap'));
        parent::tearDown();
    }

    private function home(string $path = '/', array $headers = []): string
    {
        $this->flushSession();

        return $this->get($path, $headers)->assertOk()->getContent();
    }

    public function test_each_language_has_its_own_canonical_and_both_list_the_same_alternates(): void
    {
        $home = route('home');
        $cases = [
            [$this->home('/', ['Accept-Language' => '']), 'ar', $home],
            [$this->home('/?lang=ar'), 'ar', $home],
            [$this->home('/?lang=en'), 'en', "{$home}/?lang=en"],
            // متصفح إنجليزي على "/": المحتوى إنجليزي، فالقانوني رابط الإنجليزية
            [$this->home('/', ['Accept-Language' => 'en-US']), 'en', "{$home}/?lang=en"],
        ];

        foreach ($cases as [$html, $lang, $canonical]) {
            $this->assertStringContainsString("<html lang=\"{$lang}\"", $html);
            $this->assertStringContainsString("<link rel=\"canonical\" href=\"{$canonical}\">", $html);
            $this->assertStringContainsString("<link rel=\"alternate\" hreflang=\"ar\" href=\"{$home}\">", $html);
            $this->assertStringContainsString("<link rel=\"alternate\" hreflang=\"en\" href=\"{$home}/?lang=en\">", $html);
            $this->assertStringContainsString("<link rel=\"alternate\" hreflang=\"x-default\" href=\"{$home}\">", $html);
        }
    }

    public function test_heading_structured_data_image_and_icons(): void
    {
        foreach (['ar', 'en'] as $lang) {
            $html = $this->home("/?lang={$lang}");

            $this->assertSame(1, substr_count($html, '<h1'));
            $this->assertStringContainsString("images/og-home-{$lang}.png", $html);
            $this->assertFileExists(public_path("images/og-home-{$lang}.png"));
            $this->assertStringContainsString('summary_large_image', $html);

            preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            $graph = json_decode($m[1] ?? '', true)['@graph'] ?? [];
            $this->assertSame(['WebSite', 'Organization'], array_column($graph, '@type'));
            $this->assertSame($lang, $graph[0]['inLanguage']);
            $this->assertFileExists(public_path('images/logo-512.png'));
        }

        $this->assertStringContainsString('favicon.ico', $html);
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }

    public function test_sitemap_lists_both_home_versions(): void
    {
        $home = route('home');
        app(SitemapController::class)->build();
        $xml = file_get_contents(storage_path('app/sitemap/part-pages.xml'));

        $this->assertStringContainsString("<loc>{$home}</loc>", $xml);
        $this->assertStringContainsString("<loc>{$home}/?lang=en</loc>", $xml);
        $this->assertSame(2, substr_count($xml, "hreflang=\"en\" href=\"{$home}/?lang=en\""));
        $this->assertSame(2, substr_count($xml, "hreflang=\"x-default\" href=\"{$home}\""));
    }
}
