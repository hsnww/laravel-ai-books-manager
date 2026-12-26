<?php

namespace App\Support;

/**
 * يقرأ JSON من جواب نموذج: يزيل أسوار الكود، ويأخذ ما بين أول { وآخر }، وإن فشل الفك يصلح
 * علامات التنصيص غير المهرّبة داخل النصوص (النموذج المحلي يكتب "المقدمة" داخل النبذة فينكسر JSON).
 */
class AiJson
{
    public static function decode(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false) {
            return null;
        }
        $json = substr($text, $start, $end - $start + 1);

        $data = json_decode($json, true);
        if (! is_array($data)) {
            $data = json_decode(self::repairQuotes($json), true);
        }

        return is_array($data) ? $data : null;
    }

    /**
     * داخل نص JSON: علامة " لا يليها (بعد المسافات) : أو , أو } أو ] ليست نهاية النص بل جزء منه، فتُهرَّب.
     */
    public static function repairQuotes(string $json): string
    {
        $out = '';
        $inString = false;
        $length = strlen($json);
        for ($i = 0; $i < $length; $i++) {
            $c = $json[$i];
            if ($inString && $c === '\\') {
                $out .= $c . ($json[++$i] ?? '');

                continue;
            }
            if ($c === '"') {
                if (! $inString) {
                    $inString = true;
                } else {
                    $j = $i + 1;
                    while ($j < $length && ctype_space($json[$j])) {
                        $j++;
                    }
                    if ($j >= $length || in_array($json[$j], [':', ',', '}', ']'], true)) {
                        $inString = false;
                    } else {
                        $out .= '\\"';

                        continue;
                    }
                }
            } elseif ($inString && ($c === "\n" || $c === "\r")) {
                $out .= $c === "\n" ? '\\n' : '';

                continue;
            }
            $out .= $c;
        }

        return $out;
    }
}
