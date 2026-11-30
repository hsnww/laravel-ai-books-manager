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
