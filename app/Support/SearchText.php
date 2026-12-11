<?php

namespace App\Support;

use Normalizer;

/**
 * تطبيع النص للبحث (يُستعمل نفسه عند الفهرسة وعند البحث)، والمقتطفات المظللة.
 *
 * التطبيع: NFKD ثم حذف التشكيل العربي (وبه تصير أ إ آ ؤ ئ حروفها الأصلية، لأن الهمزة والمدة
 * علامات مركّبة بعد NFKD) وعلامات اللاتينية والسيريلية، ثم توحيد ى/ی ← ي، ة ← ه، ک ← ك، ٱ ← ا،
 * والأرقام الهندية ← العربية، وحذف التطويل، ثم NFC (لتبقى علامات الهندية والبنغالية جزءًا من حروفها).
 */
class SearchText
{
    /** أقل عدد حروف للكلمة في البحث (يطابق ngram ويمنع البحث بحرف أو حرفين) */
    public const MIN_TERM = 3;

    public const MAX_TERMS = 6;

    public const MAX_LENGTH = 100;

    private const MAP = [
        'ٱ' => 'ا', 'ى' => 'ي', 'ی' => 'ي', 'ة' => 'ه', 'ک' => 'ك', 'ـ' => '',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** صور الحرف في النص الأصلي (بعد NFD) لتظليل المقتطف */
    private const VARIANTS = [
        'ا' => 'اٱ', 'ي' => 'يىی', 'ه' => 'هة', 'ك' => 'كک',
        '0' => '0٠۰', '1' => '1١۱', '2' => '2٢۲', '3' => '3٣۳', '4' => '4٤۴', '5' => '5٥۵', '6' => '6٦۶', '7' => '7٧۷', '8' => '8٨۸', '9' => '9٩۹',
    ];

    public static function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $text = Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text;
        // التشكيل العربي والهمزة والمدة المركّبة، وعلامات اللاتينية والسيريلية فقط
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}]+|(?<=[\p{Latin}\p{Cyrillic}])\p{Mn}+/u', '', $text);
        $text = strtr($text, self::MAP);
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        $text = mb_strtolower($text);

        // ما ليس حرفًا أو رقمًا أو علامة مركّبة فاصل
        return trim(preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', $text));
    }

    /**
     * كلمات البحث المطبّعة: العبارة بين علامتي تنصيص تبقى عبارة واحدة.
     *
     * @return array<int, string>
     */
    public static function terms(string $query): array
    {
        $terms = [];
        $query = mb_substr($query, 0, self::MAX_LENGTH * 2);

        if (preg_match_all('/["“”«»]([^"“”«»]+)["“”«»]/u', $query, $m)) {
            foreach ($m[1] as $phrase) {
                $terms[] = self::normalize($phrase);
            }
            $query = preg_replace('/["“”«»][^"“”«»]+["“”«»]/u', ' ', $query);
        }

        // الكلمات المنفردة الأقصر من 3 أحرف ("بن"، "في"، "of") تُهمل: لا تُضيّق البحث وتكلّف كثيرًا.
        // داخل العبارة بين علامتي تنصيص تبقى ("حي بن يقظان")
        foreach (explode(' ', self::normalize($query)) as $word) {
            if (self::letters($word) >= self::MIN_TERM) {
                $terms[] = $word;
            }
        }

        return array_values(array_unique(array_filter($terms, fn ($t) => $t !== '')));
    }

    /** عدد الحروف والأرقام (العلامات المركّبة لا تُعد حرفًا مستقلًا) */
    private static function letters(string $word): int
    {
        return mb_strlen(preg_replace('/[^\p{L}\p{N}]/u', '', $word));
    }

    /**
     * سبب رفض الاستعلام، أو null إن كان صالحًا.
     *
     * @param  array<int, string>  $terms
     */
    public static function rejection(string $query, array $terms): ?string
    {
        $length = mb_strlen(trim($query));
        if ($length === 0) {
            return 'empty';
        }
        if ($length > self::MAX_LENGTH) {
            return 'too_long';
        }
        if ($terms === []) {
            // لم تبق كلمة من 3 أحرف فأكثر
            return preg_match('/\p{L}/u', $query) ? 'short' : 'no_letters';
        }
        if (count($terms) > self::MAX_TERMS) {
            return 'too_many';
        }

        foreach ($terms as $term) {
            // كل كلمة أو عبارة فيها كلمة حقيقية واحدة على الأقل: 3 أحرف فأكثر، فيها حرف، وليست حرفًا مكررًا
            $valid = collect(explode(' ', $term))->contains(function (string $word) {
                $letters = preg_replace('/[^\p{L}\p{N}]/u', '', $word);

                return mb_strlen($letters) >= self::MIN_TERM
                    && preg_match('/\p{L}/u', $letters)
                    && count(array_unique(mb_str_split($letters))) > 1;
            });
            if (! $valid) {
                return 'short';
            }
        }

        return null;
    }

    /**
     * كلمات تكاد تكون في كل قطعة من مكتبة كتب (مطبّعة). مع فهرس ngram تمسح كل الفهرس تقريبًا
     * (بحث "كتاب" تجاوز 20 ثانية وملأ ذاكرة MySQL في الإنتاج)، ولا تضيّق النتائج. تُحذف من الاستعلام
     * إن بقيت معها كلمة أخرى، وتبقى للتظليل.
     */
    public const COMMON_WORDS = [
        'كتاب', 'الكتاب', 'كتب', 'الكتب', 'بكتاب', 'لكتاب', 'وكتاب',
        'باب', 'الباب', 'فصل', 'الفصل', 'مؤلف', 'المؤلف', 'تأليف',
        'book', 'books', 'the', 'and', 'chapter',
    ];

    /** الكلمات التي تدخل استعلام الفهرس: بلا الكلمات الشائعة، إلا إن لم يبقَ غيرها */
    public static function indexTerms(array $terms): array
    {
        static $common = null;
        $common ??= array_map([self::class, 'normalize'], self::COMMON_WORDS);
        $kept = array_values(array_filter($terms, fn ($t) => ! in_array($t, $common, true)));

        return $kept === [] ? array_values($terms) : $kept;
    }

    /** استعلام BOOLEAN لـ MySQL: كل كلمة أو عبارة مطلوبة (+"...")؛ لا عوامل من المستخدم */
    public static function booleanQuery(array $terms): string
    {
        // الكلمات مطبّعة: حروف وأرقام ومسافات فقط، فلا يبقى فيها " أو + أو * أو غيرها
        return implode(' ', array_map(fn ($t) => '+"' . $t . '"', self::indexTerms($terms)));
    }

    /** نمط يطابق أي كلمة من الكلمات في النص الأصلي (بعد NFD) متسامحًا مع التشكيل وصور الحروف */
    public static function pattern(array $terms): ?string
    {
        $alternatives = [];
        foreach ($terms as $term) {
            $parts = [];
            foreach (mb_str_split($term) as $char) {
                if ($char === ' ') {
                    $parts[] = '[^\p{L}\p{N}]+';

                    continue;
                }
                $variants = self::VARIANTS[$char] ?? $char;
                $class = mb_strlen($variants) > 1 ? '[' . preg_quote($variants, '/') . ']' : preg_quote($char, '/');
                // بعد كل حرف: تشكيل أو همزة مركّبة أو تطويل
                $parts[] = $class . '[\p{Mn}\x{0640}]*';
            }
            if ($parts) {
                $alternatives[] = implode('', $parts);
            }
        }

        return $alternatives ? '/(' . implode('|', $alternatives) . ')/iu' : null;
    }

    /**
     * مقتطف HTML آمن حول أول تطابق، والكلمات مظللة بـ <mark>.
     */
    public static function snippet(string $text, array $terms, int $radius = 120): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $nfd = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        $pattern = self::pattern($terms);

        $start = 0;
        if ($pattern && preg_match($pattern, $nfd, $m, PREG_OFFSET_CAPTURE)) {
            $offset = mb_strlen(substr($nfd, 0, $m[0][1]));
            $start = max(0, $offset - $radius);
        }

        $piece = mb_substr($nfd, $start, $radius * 2 + 40);
        // لا نقطع كلمة في الطرفين
        if ($start > 0) {
            $piece = preg_replace('/^\S*\s/u', '', $piece);
        }
        $more = $start + mb_strlen($piece) < mb_strlen($nfd);
        if ($more) {
            $piece = preg_replace('/\s\S*$/u', '', $piece);
        }

        $html = '';
        $segments = $pattern ? preg_split($pattern, $piece, -1, PREG_SPLIT_DELIM_CAPTURE) : [$piece];
        foreach ($segments as $i => $segment) {
            $segment = e(Normalizer::normalize($segment, Normalizer::FORM_C) ?: $segment);
            $html .= $i % 2 === 1 ? '<mark>' . $segment . '</mark>' : $segment;
        }

        return ($start > 0 ? '… ' : '') . $html . ($more ? ' …' : '');
    }

    /** نص مناسب للبحث: بلا رموز Markdown (العناوين والتغليظ والجداول والروابط) */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '', $text);           // صور
        $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);          // روابط
        $text = preg_replace('/^\s{0,3}(#{1,6}|>+|[-*+]\s|\d+[.)]\s)\s*/mu', '', $text);
        $text = preg_replace('/(\*\*|__|\*|`+|~~)/u', '', $text);
        $text = preg_replace('/^[ \t]*\|?[ \t:|-]+\|[ \t:|-]*$/mu', '', $text); // فواصل الجداول
        $text = str_replace('|', ' ', $text);
        $text = strip_tags($text);

        return trim(preg_replace("/[ \t]+/u", ' ', $text));
    }
}
