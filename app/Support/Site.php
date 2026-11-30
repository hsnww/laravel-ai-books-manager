<?php

namespace App\Support;

use Illuminate\Support\Facades\App;

/**
 * اسم الموقع ووصفه بلغة الواجهة الحالية (config/site.php، ويمكن تغييرهما من .env).
 * في القوالب: {{ \App\Support\Site::name() }} و {{ \App\Support\Site::description() }}
 */
class Site
{
    public static function name(?string $locale = null): string
    {
        return self::pick('site.name', $locale) ?: 'Nibras Books';
    }

    public static function description(?string $locale = null): string
    {
        return self::pick('site.description', $locale);
    }

    private static function pick(string $key, ?string $locale): string
    {
        $values = (array) config($key, []);
        $locale = strtolower(substr($locale ?? App::getLocale(), 0, 2));

        return (string) ($values[$locale] ?? $values['en'] ?? '');
    }
}
