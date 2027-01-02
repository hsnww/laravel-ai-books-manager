<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * تخزين الصفحات العامة كاملة للزوار (والزواحف): الصفحة تُبنى مرة ثم تُقدَّم جاهزة.
 *
 * الإبطال بالإصدارات لا بالحذف: مفتاح الصفحة يتضمن رقم إصدار كتابها (أو إصدار القوائم)
 * ورقم إصدار عام، وأي تغيير يرفع الرقم فتصير النسخ القديمة غير مستعملة وتُحذف بعد انتهاء مدتها.
 * الملفات مضغوطة في storage/framework/cache/pages (خارج المجلد المشترك: تُفقد مع النشر ولا بأس).
 */
class PageCache
{
    /** مكان رمز CSRF في الصفحة المخزنة: يوضع رمز جلسة الزائر عند التقديم */
    public const TOKEN = '__PAGE_CACHE_CSRF__';

    /** خاصية الطلب التي يطلب بها page-cache:warm نسخة لا يزيد عمرها على هذه الثواني */
    public const MAX_AGE = 'page_cache_max_age';

    public const BOOK_TTL = 43200;   // 12 ساعة

    public const LISTING_TTL = 1800; // نصف ساعة: الرئيسية والمكتبة تتغيران مع كل كتاب

    public static function enabled(): bool
    {
        return (bool) config('cache.pages.enabled', true);
    }

    public static function directory(): string
    {
        return (string) config('cache.pages.path', storage_path('framework/cache/pages'));
    }

    public static function version(string $scope): int
    {
        return (int) Cache::get("page-cache:v:{$scope}", 0);
    }

    public static function bumpBook(int|string|null $bookId): void
    {
        if ($bookId) {
            self::bump("book:{$bookId}");
        }
    }

    public static function bumpListing(): void
    {
        self::bump('listing');
    }

    /** إعدادات الموقع والتصنيفات والأغلفة: كل الصفحات */
    public static function bumpAll(): void
    {
        self::bump('all');
    }

    /** @return array{html: string, headers: array<string, string>}|null */
    public static function get(string $key, int $ttl): ?array
    {
        $path = self::path($key);
        $mtime = @filemtime($path);
        if ($mtime === false || $mtime < time() - $ttl) {
            return null;
        }

        $data = @gzuncompress((string) @file_get_contents($path));
        $page = $data === false ? null : @unserialize($data, ['allowed_classes' => false]);

        return is_array($page) && isset($page['html']) ? $page : null;
    }

    public static function put(string $key, string $html, array $headers): void
    {
        $path = self::path($key);
        File::ensureDirectoryExists(dirname($path));

        // كتابة ذرية: لا يقرأ طلب آخر ملفًا نصف مكتوب
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, gzcompress(serialize(['html' => $html, 'headers' => $headers]), 6)) !== false) {
            @rename($tmp, $path);
        }
        @unlink($tmp);

        // تنظيف عرضي: لا مُجدوِل على الخادم، فيحذف طلب من كل 500 النسخ المنتهية
        if (random_int(1, 500) === 1) {
            self::prune();
        }
    }

    /** يحذف النسخ الأقدم من أطول مدة: نسخ الإصدارات القديمة لا تُقرأ بعدها أبدًا */
    public static function prune(): int
    {
        $limit = time() - max(self::BOOK_TTL, self::LISTING_TTL);
        $deleted = 0;
        foreach (glob(self::directory() . '/*/*') ?: [] as $file) {
            if (@filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public static function flush(): void
    {
        File::deleteDirectory(self::directory());
    }

    private static function bump(string $scope): void
    {
        // بعد التزام المعاملة الجارية (أو فورًا إن لم توجد): الكتابة في جدول cache داخلها تقفل صفوفه حتى
        // نهايتها، وتعارض الأقفال يلغي المعاملة كلها. ورفع الرقم قبل الالتزام يخزن الصفحة بالبيانات القديمة
        DB::afterCommit(fn () => rescue(fn () => retry(3, function () use ($scope) {
            // مخزن قاعدة البيانات لا يُنشئ المفتاح في increment: أول رفع يكتبه
            if (Cache::increment("page-cache:v:{$scope}") === false) {
                Cache::forever("page-cache:v:{$scope}", 1);
            }
        }, 50)));
    }

    private static function path(string $key): string
    {
        $hash = hash('sha256', $key);

        return self::directory() . '/' . substr($hash, 0, 2) . '/' . $hash . '.gz';
    }
}
