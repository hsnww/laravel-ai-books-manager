<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * يكشف لغة نص الكتاب محليًا (بلا ذكاء اصطناعي ولا تكلفة): من الأبجدية أولًا، ثم من الكلمات الشائعة
 * للتمييز بين اللغات التي تشترك في أبجدية (العربية/الفارسية/الأردية، واللغات اللاتينية).
 * يعيد اسم اللغة كما يستخدمه الموقع (English, Arabic, Russian...) أو null إن لم يكفِ النص.
 */
class LanguageDetector
{
    /** كلمات شائعة جدًا لكل لغة (بأحرف صغيرة) */
    private const WORDS = [
        'Arabic' => ['في', 'من', 'على', 'إلى', 'أن', 'التي', 'الذي', 'هذا', 'هذه', 'كان', 'عن', 'مع', 'لا', 'ما'],
        'Persian' => ['است', 'این', 'که', 'را', 'با', 'های', 'برای', 'می', 'آن', 'شود', 'بود', 'هم'],
        'Urdu' => ['ہے', 'کے', 'کی', 'میں', 'اور', 'سے', 'کو', 'یہ', 'ہیں', 'نے', 'کا', 'تھا'],
        'English' => ['the', 'and', 'of', 'to', 'in', 'is', 'that', 'for', 'it', 'with', 'as', 'was', 'you', 'this'],
        'French' => ['le', 'la', 'les', 'et', 'des', 'est', 'une', 'pour', 'dans', 'que', 'qui', 'pas', 'du', 'au'],
        'Spanish' => ['el', 'la', 'los', 'las', 'y', 'que', 'del', 'por', 'con', 'una', 'para', 'es', 'se', 'como'],
        'German' => ['der', 'die', 'und', 'das', 'ist', 'nicht', 'ein', 'eine', 'mit', 'auf', 'den', 'sich', 'zu', 'auch'],
        'Italian' => ['il', 'di', 'che', 'e', 'la', 'per', 'non', 'una', 'sono', 'gli', 'del', 'della', 'con', 'si'],
        'Portuguese' => ['o', 'de', 'que', 'e', 'do', 'da', 'em', 'um', 'para', 'não', 'uma', 'os', 'com', 'se'],
        'Indonesian' => ['yang', 'dan', 'di', 'ini', 'itu', 'dengan', 'untuk', 'tidak', 'dari', 'dalam', 'akan', 'pada', 'juga', 'ke'],
        'Turkish' => ['ve', 'bir', 'bu', 'da', 'de', 'için', 'ile', 'olarak', 'çok', 'daha', 'gibi', 'ama', 'ne', 'mi'],
    ];

    /** الأبجدية ← اللغة المرشحة (أو المجموعة التي تُحسم بالكلمات) */
    private const SCRIPTS = [
        'Arabic' => '\p{Arabic}',
        'Russian' => '\p{Cyrillic}',
        'Chinese' => '\p{Han}',
        'Japanese' => '\p{Hiragana}\p{Katakana}',
        'Korean' => '\p{Hangul}',
        'Hindi' => '\p{Devanagari}',
        'Bengali' => '\p{Bengali}',
        'Latin' => '\p{Latin}',
    ];

    public function detect(string $text): ?string
    {
        $text = mb_substr($text, 0, 20000);
        $counts = [];
        foreach (self::SCRIPTS as $name => $class) {
            $counts[$name] = preg_match_all("/[{$class}]/u", $text);
        }
        arsort($counts);
        $script = array_key_first($counts);
        $letters = array_sum($counts);
        if ($letters < 40) {
            return null;
        }

        // اليابانية تكتب بالكانجي (Han) مع الكانا: وجود الكانا يحسمها
        if ($script === 'Chinese' && $counts['Japanese'] > $counts['Chinese'] * 0.1) {
            return 'Japanese';
        }

        return match ($script) {
            'Arabic' => $this->byWords($text, ['Arabic', 'Persian', 'Urdu']) ?? 'Arabic',
            'Latin' => $this->byWords($text, ['English', 'French', 'Spanish', 'German', 'Italian', 'Portuguese', 'Turkish', 'Indonesian']),
            default => $script,
        };
    }

    /** لغة نص الكتاب من ملفات فصوله (أو ملفه النصي الأصلي) */
    public function detectBook(string $bookIdentify): ?string
    {
        $disk = Storage::disk('books');
        $sample = '';
        // ملفات حتى نجمع نصًا كافيًا (الملفات الأولى قد تكون صفحات عنوان قصيرة أو فارغة)
        foreach (glob($disk->path("extracted_texts/" . basename($bookIdentify)) . '/*.txt') ?: [] as $file) {
            $sample .= ' ' . file_get_contents($file, false, null, 0, 6000);
            if (mb_strlen($sample) >= 15000) {
                break;
            }
        }
        if (trim($sample) === '' && ($source = \App\Models\Book::sourceTextPath($bookIdentify)) && str_ends_with($source, '.txt')) {
            $sample = (string) file_get_contents($disk->path($source), false, null, 0, 30000);
        }

        return trim($sample) === '' ? null : $this->detect($sample);
    }

    /** هل العنوان مكتوب بأبجدية اللغة؟ (عنوان لاتيني في سجل عربي ليس "عنوانًا عربيًا") */
    public function matchesScript(string $text, string $language): bool
    {
        $class = match ($language) {
            'Arabic', 'Persian', 'Urdu' => '\p{Arabic}',
            'Russian' => '\p{Cyrillic}',
            'Chinese' => '\p{Han}',
            'Japanese' => '\p{Han}\p{Hiragana}\p{Katakana}',
            'Korean' => '\p{Hangul}',
            'Hindi' => '\p{Devanagari}',
            'Bengali' => '\p{Bengali}',
            default => '\p{Latin}',
        };

        return (bool) preg_match("/[{$class}]/u", $text);
    }

    private function byWords(string $text, array $candidates): ?string
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) < 20) {
            return $candidates[0];
        }
        $freq = array_count_values($words);

        $scores = [];
        foreach ($candidates as $lang) {
            $scores[$lang] = array_sum(array_map(fn ($w) => $freq[$w] ?? 0, self::WORDS[$lang] ?? []));
        }
        arsort($scores);

        return reset($scores) > 0 ? array_key_first($scores) : $candidates[0];
    }
}
