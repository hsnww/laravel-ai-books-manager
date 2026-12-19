<?php

namespace Tests\Feature;

use App\Http\Controllers\SitemapController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * الخريطة تُبنى ملفات على القرص وتُقدَّم منها (لا قطعة كبيرة في الكاش تُفك مع كل طلب)،
 * وبعد إبطالها تُقدَّم الملفات القديمة فورًا وتُبنى من جديد بعد الرد.
 */
class SitemapFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(storage_path('app/sitemap'));
        Cache::forget(SitemapController::FRESH_KEY);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/sitemap'));
        parent::tearDown();
    }

    public function test_builds_files_and_serves_index_and_parts(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString(route('sitemap.part', 'pages'), file_get_contents($response->baseResponse->getFile()->getPathname()));

        $this->assertFileExists(storage_path('app/sitemap/index.xml'));
        $this->assertTrue(Cache::has(SitemapController::FRESH_KEY));

        $this->assertStringContainsString(route('home'), $this->xml('/sitemaps/pages.xml'));
        $this->get('/sitemaps/fr.xml')->assertNotFound();

        $this->assertArrayHasKey(route('home'), app(SitemapController::class)->entries());
    }

    public function test_links_use_the_site_address_whatever_host_triggered_the_build(): void
    {
        config(['app.url' => 'https://example.org']);

        $xml = $this->xml('http://127.0.0.1:8100/sitemap.xml');
        $this->assertStringContainsString('https://example.org/sitemaps/pages.xml', $xml);
        $this->assertStringNotContainsString('127.0.0.1', $xml);
        $this->assertStringContainsString('<loc>https://example.org</loc>', file_get_contents(storage_path('app/sitemap/part-pages.xml')));
    }

    public function test_after_invalidation_serves_old_files_and_rebuilds(): void
    {
        $this->get('/sitemap.xml')->assertOk();
        file_put_contents(storage_path('app/sitemap/index.xml'), '<old/>');
        Cache::forget(SitemapController::FRESH_KEY);

        // بناء آخر جارٍ (يحمل القفل): الملف القديم يُقدَّم فورًا، لا انتظار ولا بناء ثانٍ
        $lock = Cache::lock('sitemap:build', 600);
        $lock->get();
        $this->assertStringContainsString('<old/>', $this->xml('/sitemap.xml'));
        $lock->release();

        // بلا بناء جارٍ: يُقدَّم القديم ويُبنى من جديد بعد الرد
        $this->get('/sitemap.xml')->assertOk();
        $this->assertTrue(Cache::has(SitemapController::FRESH_KEY));
        $this->assertStringNotContainsString('<old/>', $this->xml('/sitemap.xml'));
    }

    private function xml(string $uri): string
    {
        return file_get_contents($this->get($uri)->assertOk()->baseResponse->getFile()->getPathname());
    }
}
