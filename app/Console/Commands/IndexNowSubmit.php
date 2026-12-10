<?php

namespace App\Console\Commands;

use App\Http\Controllers\SitemapController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * يبلغ محركات IndexNow (Bing وYandex وSeznam وNaver...) بالصفحات الجديدة والمعدلة والمحذوفة.
 * يقارن خريطة الموقع الحالية بآخر ما أُرسل (storage/app/indexnow.json)، فيرسل الفرق فقط.
 * يُشغَّل دوريًا (مجدول Forge كل 30 دقيقة): php artisan indexnow:submit
 */
class IndexNowSubmit extends Command
{
    protected $signature = 'indexnow:submit
        {--dry-run : عرض ما سيُرسل دون إرسال}
        {--all : إرسال كل روابط الخريطة لا الفرق فقط}';

    protected $description = 'إبلاغ محركات البحث (IndexNow) بالصفحات الجديدة والمعدلة';

    /** أقصى عدد روابط في الطلب الواحد (حد البروتوكول 10000) */
    private const CHUNK = 10000;

    public function handle(): int
    {
        if (! app()->isProduction() && ! $this->option('dry-run')) {
            $this->warn('خارج الإنتاج: لا إرسال (استعمل --dry-run للمعاينة)');

            return self::SUCCESS;
        }

        $statePath = storage_path('app/indexnow.json');
        $previous = is_file($statePath) ? (json_decode((string) file_get_contents($statePath), true) ?: []) : [];

        // الخريطة مخزنة نصف ساعة: نقرأها طازجة حتى لا يفوتنا تعديل حديث
        Cache::forget('sitemap.xml');
        $current = app(SitemapController::class)->entries();

        $changed = $this->option('all')
            ? array_keys($current)
            : array_keys(array_filter($current, fn ($lastmod, $url) => ! array_key_exists($url, $previous) || $previous[$url] !== $lastmod, ARRAY_FILTER_USE_BOTH));
        // صفحات خرجت من الخريطة (كتاب أُخفي، نسخة حُذفت): نبلغ بها أيضًا ليُعاد زحفها فتسقط من الفهرس
        $removed = array_keys(array_diff_key($previous, $current));
        $urls = array_values(array_unique([...$changed, ...$removed]));

        $this->info(count($current) . ' رابطًا في الخريطة: ' . count($changed) . ' جديد/معدل، ' . count($removed) . ' محذوف');
        if ($urls === []) {
            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            foreach (array_slice($urls, 0, 20) as $url) {
                $this->line('  ' . $url);
            }

            return self::SUCCESS;
        }

        $key = config('services.indexnow.key');
        $host = parse_url(config('app.url'), PHP_URL_HOST);
        foreach (array_chunk($urls, self::CHUNK) as $chunk) {
            $response = Http::timeout(60)->acceptJson()->post(config('services.indexnow.endpoint'), [
                'host' => $host,
                'key' => $key,
                'keyLocation' => route('indexnow.key', $key),
                'urlList' => $chunk,
            ]);
            // 200: قُبل، 202: قُبل والمفتاح قيد التحقق. غير ذلك: لا نحفظ الحالة فيُعاد الإرسال في المرة القادمة
            if (! in_array($response->status(), [200, 202], true)) {
                $this->error('رفض IndexNow الطلب: HTTP ' . $response->status() . ' ' . mb_substr($response->body(), 0, 300));

                return self::FAILURE;
            }
            $this->info('أُرسل ' . count($chunk) . ' رابطًا (HTTP ' . $response->status() . ')');
        }

        file_put_contents($statePath, json_encode($current, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
