<?php

namespace App\Console\Commands;

use App\Support\PageCache;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;

/**
 * يجهّز الصفحة الرئيسية المخزنة قبل انتهاء مدتها (PageCache::LISTING_TTL)، فلا ينتظر زائر بناءها (كان حتى 4 ثوانٍ).
 * يشغّله cron الخادم كل 5 دقائق: لا يبني إلا نسخة مفقودة (بعد نشر أو تعديل كتاب) أو أقدم من --max-age،
 * والنسخة القديمة تُقدَّم للزوار حتى تحل الجديدة محلها.
 */
class PageCacheWarm extends Command
{
    protected $signature = 'page-cache:warm {--max-age=1200 : أقصى عمر للنسخة بالثواني قبل تجديدها}';

    protected $description = 'Rebuild the cached home page before it expires';

    /** كل نسخ الرئيسية في CachePublicPage: [الرابط، لغة المتصفح] */
    private const PAGES = [
        ['/', 'ar'],
        ['/', 'en'],
        ['/?lang=ar', 'ar'],
        ['/?lang=en', 'en'],
    ];

    public function handle(): int
    {
        if (! PageCache::enabled()) {
            $this->info('Page cache is disabled.');

            return self::SUCCESS;
        }

        // خادم بطيء قد يطيل تشغيلًا حتى موعد التالي: لا يعملان معًا
        $lock = Cache::lock('page-cache:warm', 240);
        if (! $lock->get()) {
            $this->info('Already running.');

            return self::SUCCESS;
        }

        // جلسة في الذاكرة: لا يضيف كل تشغيل صفوفًا إلى جدول الجلسات
        config(['session.driver' => 'array']);

        try {
            $ok = true;
            foreach (self::PAGES as [$uri, $language]) {
                $ok = $this->warm($uri, $language) && $ok;
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function warm(string $uri, string $language): bool
    {
        // العنوان الرسمي وحده تُخزن صفحاته (CachePublicPage::key)
        $request = Request::create(rtrim((string) config('app.url'), '/') . $uri, 'GET', server: [
            'HTTP_ACCEPT_LANGUAGE' => $language,
            'HTTP_USER_AGENT' => 'page-cache-warm',
        ]);
        $request->attributes->set(PageCache::MAX_AGE, (int) $this->option('max-age'));

        // كل طلب زائر جديد: لغة الطلب السابق محفوظة في الجلسة
        $this->laravel['session']->forgetDrivers();
        $this->laravel->forgetInstance('session.store');
        Facade::clearResolvedInstance('session.store');

        $start = microtime(true);
        $response = $this->laravel->make(Kernel::class)->handle($request);
        $state = $response->headers->get('X-Page-Cache');

        $this->line(sprintf('%s [%s] %d %s %.2fs', $uri, $language, $response->getStatusCode(),
            ['MISS' => 'rebuilt', 'HIT' => 'fresh'][$state] ?? 'not cached', microtime(true) - $start));

        return $response->getStatusCode() === 200 && $state !== null;
    }
}
