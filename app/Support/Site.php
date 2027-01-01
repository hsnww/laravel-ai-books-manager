<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\App;

/**
 * اسم الموقع وشعاره النصي ووصفه بلغة الواجهة الحالية.
 * الأولوية: صفحة "إعدادات الموقع" في لوحة التحكم، ثم config/site.php (ومنه .env)، ثم الإنجليزية.
 * في القوالب: {{ \App\Support\Site::name() }} و ::tagline() و ::description()
 */
class Site
{
    public const LOCALES = ['ar' => 'العربية', 'en' => 'English'];

    public const FIELDS = ['name', 'tagline', 'description'];

    public static function name(?string $locale = null): string
    {
        return self::pick('name', $locale) ?: 'Nibras Books';
    }

    /** الاسم القصير للعناوين والجمل: "نبراس | Nibras" ← "نبراس" */
    public static function shortName(?string $locale = null): string
    {
        return trim(explode('|', self::name($locale))[0]) ?: self::name($locale);
    }

    /** عبارة قصيرة تحت الاسم في رأس الموقع */
    public static function tagline(?string $locale = null): string
    {
        return self::pick('tagline', $locale);
    }

    /** وصف أطول: الصفحة الرئيسية ووسوم محركات البحث والمشاركة */
    public static function description(?string $locale = null): string
    {
        return self::pick('description', $locale);
    }

    /** الشبكات المعروفة: المفتاح ← [الاسم، أيقونة Font Awesome] */
    public const SOCIAL = [
        'x' => ['X', null],
        'facebook' => ['Facebook', 'fa-facebook-f'],
        'instagram' => ['Instagram', 'fa-instagram'],
        'youtube' => ['YouTube', 'fa-youtube'],
        'telegram' => ['Telegram', 'fa-telegram-plane'],
        'linkedin' => ['LinkedIn', 'fa-linkedin-in'],
    ];

    /**
     * حسابات التواصل المضبوطة فقط: ['x' => 'https://x.com/nibrasbooks', ...]
     * (إعدادات الموقع أولًا، ثم config/site.php)
     *
     * @return array<string, string>
     */
    public static function social(): array
    {
        $links = [];
        foreach (array_keys(self::SOCIAL) as $network) {
            $url = SiteSetting::value("social_{$network}") ?? config("site.social.{$network}");
            if (is_string($url) && preg_match('#^https?://#i', trim($url))) {
                $links[$network] = trim($url);
            }
        }

        return $links;
    }

    /**
     * حساب الموقع على X بصيغة @name: من X_HANDLE إن ضُبط، وإلا من رابط X في حسابات التواصل.
     * يُستعمل في مشاركات X (via) وفي سلاسل X التي يكتبها المعالج ({handle}).
     */
    public static function xHandle(): string
    {
        $handle = trim((string) config('services.x.handle'));
        if ($handle === '' && ($url = self::social()['x'] ?? null)) {
            $handle = (string) (explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0] ?? '');
        }

        return $handle === '' ? '' : '@' . ltrim($handle, '@');
    }

    /**
     * معرّف Google Analytics (G-...) إن كان مضبوطًا وصالحًا، وفي الإنتاج فقط:
     * زيارات التطوير لا تختلط بإحصاءات الموقع الحقيقية.
     */
    public static function gaId(): ?string
    {
        if (! App::environment('production')) {
            return null;
        }

        $id = strtoupper(trim((string) (SiteSetting::value('ga_measurement_id') ?? config('site.ga_measurement_id'))));

        return preg_match('/^G-[A-Z0-9]{4,20}$/', $id) ? $id : null;
    }

    /**
     * رابط الصفحة الرئيسية بلغة معيّنة، لوسوم canonical وhreflang وخريطة الموقع.
     * "/" هي النسخة العربية (ما يراه الزاحف بلا تفضيل لغة، والمفهرسة أصلًا)، وللإنجليزية رابطها.
     */
    public static function homeUrl(string $locale): string
    {
        return route('home') . ($locale === 'ar' ? '' : "/?lang={$locale}");
    }

    private static function pick(string $field, ?string $locale): string
    {
        $locale = strtolower(substr($locale ?? App::getLocale(), 0, 2));

        foreach (array_unique([$locale, 'en']) as $l) {
            $value = SiteSetting::value("{$field}_{$l}") ?? config("site.{$field}.{$l}");
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
