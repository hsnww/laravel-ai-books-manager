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
