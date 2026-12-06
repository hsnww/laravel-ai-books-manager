<?php

namespace App\Support;

use Locale;
use ResourceBundle;

/**
 * أسماء اللغات لأي لغة في العالم (لا لغات الموقع فقط): رمز ISO 639 ← اسمها بلغة الواجهة، من مكتبة intl.
 * لغة الكتاب الأصلية قد تكون أي لغة (الروسية، الصينية، اللاتينية...).
 */
class Languages
{
    /** "ru" أو "Russian" أو "arabic" ← رمز اللغة ("ru"، "ar")، أو null */
    public static function code(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^[a-z]{2,3}$/', $value)) {
            return $value;
        }
        // اسم إنجليزي (Arabic، Russian): يُطابق بأسماء intl الإنجليزية
        foreach (self::codes() as $code) {
            if (strtolower(Locale::getDisplayLanguage($code, 'en')) === $value) {
                return $code;
            }
        }

        return null;
    }

    /** اسم اللغة بلغة الواجهة: ("ru", "ar") ← "الروسية" */
    public static function name(?string $code, ?string $locale = null): ?string
    {
        $code = self::code($code);
        if ($code === null) {
            return null;
        }
        $name = Locale::getDisplayLanguage($code, $locale ?? app()->getLocale());

        // intl يعيد الرمز نفسه للغة لا يعرفها
        return $name !== '' && $name !== $code ? $name : null;
    }

    /**
     * كل اللغات المعروفة: رمز ← اسمها بلغة الواجهة، مرتبة بالاسم (لقائمة الاختيار في لوحة التحكم)
     *
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $options = [];
        foreach (self::codes() as $code) {
            if ($name = self::name($code, $locale)) {
                $options[$code] = $name;
            }
        }
        asort($options);

        return $options;
    }

    /** @return list<string> رموز اللغات (بلا لهجات أو مناطق) */
    private static function codes(): array
    {
        static $codes = null;

        return $codes ??= array_values(array_unique(array_filter(
            ResourceBundle::getLocales(''),
            fn ($l) => preg_match('/^[a-z]{2,3}$/', $l)
        )));
    }
}
