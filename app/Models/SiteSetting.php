<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** إعداد واحد من إعدادات الموقع (صفحة "إعدادات الموقع" في لوحة التحكم) */
class SiteSetting extends Model
{
    private const CACHE_KEY = 'site_settings';

    protected $fillable = ['key', 'value'];

    /** @var array<string, string>|null كل الإعدادات في الطلب الحالي (تُقرأ مرة واحدة) */
    private static ?array $loaded = null;

    /** @return array<string, string> */
    public static function allValues(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        try {
            return self::$loaded = Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            // قبل تشغيل migrate (أو بلا قاعدة بيانات): القيم الافتراضية من config/site.php
            return self::$loaded = [];
        }
    }

    public static function value(string $key): ?string
    {
        $value = self::allValues()[$key] ?? null;

        return $value === null || trim($value) === '' ? null : $value;
    }

    /** @param  array<string, ?string>  $values */
    public static function saveMany(array $values): void
    {
        foreach ($values as $key => $value) {
            self::updateOrCreate(['key' => $key], ['value' => $value === null ? null : trim($value)]);
        }
        Cache::forget(self::CACHE_KEY);
        self::$loaded = null;
    }
}
