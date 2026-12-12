<?php

namespace App\Services;

use RuntimeException;

/**
 * يقترح تقسيمًا موضوعيًا لفصل طويل: مواضع انتقال الموضوع داخل نصه وعنوانًا وصفيًا لكل قسم.
 * يعمل على نافذة واحدة من الفقرات في كل طلب، والصفحة تكرر الطلب حتى نهاية الفصل
 * (فلا يطول طلب واحد ويظهر التقدم). لا يُحفظ شيء: الصفحة تعرض الاقتراحات للمراجعة.
 */
class ChapterSectionService
{
    /** حجم النافذة بأحرف النص المرسل: Gemini وClaude يتسعان لنص طويل، والنموذج المحلي سياقه 16 ألف توكن */
    private const WINDOW_CHARS = 60000;

    private const LOCAL_WINDOW_CHARS = 16000;

    /** أقصى طول يُرسل من كل فقرة: بداية الفقرة تكفي غالبًا لمعرفة موضوعها */
    private const PARAGRAPH_CHARS = 450;

    private const LOCAL_PARAGRAPH_CHARS = 260;

    /** أقصى انتظار (ثوانٍ) لجهاز المعالجة عبر المرحّل */
    private const LOCAL_WAIT = 300;

    /** أقصر قسم مقبول نسبةً إلى الحجم المطلوب: يمنع أقسامًا من فقرة أو فقرتين */
    private const MIN_SHARE = 0.4;

    public function __construct(private AiProcessorService $ai)
    {
    }

    /**
     * نافذة واحدة تبدأ من الفقرة $from داخل الفصل [$from, $to).
     *
     * @param  array<int, array{t: string}>  $paragraphs  فقرات الملف كاملة
     * @param  bool  $continued  $from ليست بداية قسم (النافذة السابقة لم تجد فيها حدًا)
     * @return array{sections: array<int, array{start: int, title: string}>, next: ?int, continued: bool}
     *                           الأقسام بترتيب النص (أولها $from إن لم تكن متابعة)، وبداية النافذة التالية أو null عند نهاية الفصل،
     *                           و continued: النافذة التالية تتابع قسمًا بدأ قبلها (لا حد في هذه النافذة)
     */
    public function window(array $paragraphs, int $from, int $to, int $target, string $language, ?string $provider, ?string $previous = null, bool $continued = false): array
    {
        $this->ai->useProvider($provider);
        $local = $provider === 'local';
        $words = array_map(fn ($p) => $this->words($p['t']), $paragraphs);

        // حدود النافذة: ميزانية الأحرف المرسلة، وبحد أقصى ثمانية أقسام بالحجم المطلوب
        $budget = $local ? self::LOCAL_WINDOW_CHARS : self::WINDOW_CHARS;
        $cut = $local ? self::LOCAL_PARAGRAPH_CHARS : self::PARAGRAPH_CHARS;
        $lines = [];
        $chars = 0;
        $windowWords = 0;
        $end = $from;
        while ($end < $to && ($end === $from || ($chars < $budget && $windowWords < 8 * $target))) {
            $text = trim(preg_replace('/\s+/u', ' ', $paragraphs[$end]['t']));
            $text = mb_strlen($text) > $cut ? mb_substr($text, 0, $cut) . '…' : $text;
            $line = "[{$end}|{$words[$end]}w] {$text}";
            $lines[] = $line;
            $chars += mb_strlen($line) + 1;
            $windowWords += $words[$end];
            $end++;
        }
        $last = $end >= $to;

        $rows = $this->ask($lines, $from, $end, $target, $language, $previous, $continued, $local, $windowWords);
        $starts = $this->clean($rows, $from, $end, $to, $words, $target, $continued);

        // ليست النافذة الأخيرة: آخر حد قد يكون مقطوعًا بنهاية النافذة، فنبدأ منه النافذة التالية
        // ليُرى قسمه كاملًا ويُسمّى من نصه. نافذة بلا حد: نتابع من نهايتها دون بداية قسم جديد.
        $next = null;
        $boundaries = [];
        if (! $last) {
            $boundaries = array_filter(array_keys($starts), fn ($s) => $s > $from);
            if ($boundaries !== []) {
                $next = max($boundaries);
                unset($starts[$next]);
            } else {
                $next = $end;
            }
        }

        $sections = [];
        foreach ($starts as $start => $title) {
            $sections[] = ['start' => $start, 'title' => $title];
        }

        return ['sections' => $sections, 'next' => $next, 'continued' => $next !== null && $boundaries === []];
    }

    /** @return array<int, array{start: int, title: string}> صفوف جواب النموذج كما هي */
    private function ask(array $lines, int $from, int $end, int $target, string $language, ?string $previous, bool $continued, bool $local, int $windowWords): array
    {
        $prompt = $this->prompt($lines, $from, $end, $target, $language, $previous, $continued);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($local) {
                $max = (int) ceil($windowWords / ($target * self::MIN_SHARE)) + 2;
                $result = $this->ai->localJson($prompt, $this->schema($from, $end, $max), 0.2, 70 * $max + 300, self::LOCAL_WAIT);
                if ($result['success']) {
                    $rows = $result['data']['sections'] ?? null;
                } elseif (str_contains($result['error'], 'JSON') || str_contains($result['error'], 'LOCAL_AI_MAX_TOKENS')) {
                    $rows = null;
                } else {
                    throw new RuntimeException($result['error']);
                }
            } else {
                $result = $this->ai->completeLight($prompt);
                if (! $result['success']) {
                    if (! str_contains($result['error'], 'الحد الأقصى')) {
                        throw new RuntimeException($result['error']);
                    }
                    $rows = null;
                } else {
                    $rows = $this->decode($result['text']);
                }
            }
            if (is_array($rows)) {
                return $rows;
            }
        }

        throw new RuntimeException(__('The AI reply could not be read. Try again.'));
    }

    /**
     * يقبل حدودًا صالحة فقط: داخل النافذة، بترتيب النص، ولا يقصر قسم عن الحد الأدنى
     * (ولا القسم الأخير قبل نهاية الفصل).
     *
     * @return array<int, string> بداية القسم ← العنوان
     */
    private function clean(array $rows, int $from, int $end, int $to, array $words, int $target, bool $continued): array
    {
        $titles = [];
        foreach ($rows as $row) {
            $start = filter_var($row['start'] ?? null, FILTER_VALIDATE_INT);
            $title = trim((string) ($row['title'] ?? ''));
            if ($start !== false && $start >= $from && $start < $end && $title !== '') {
                $titles[$start] ??= mb_substr($title, 0, 200);
            }
        }
        ksort($titles);

        $min = self::MIN_SHARE * $target;
        $size = fn (int $a, int $b) => array_sum(array_slice($words, $a, $b - $a));

        $kept = [];
        $previous = $from;
        foreach ($titles as $start => $title) {
            if ($start === $from) {
                continue;
            }
            if ($size($previous, $start) >= $min && $size($start, $to) >= $min) {
                $kept[$start] = $title;
                $previous = $start;
            }
        }

        // عنوان القسم الذي يبدأ النافذة (ما لم تكن متابعة لقسم بدأ قبلها)
        if (! $continued && isset($titles[$from])) {
            $kept = [$from => $titles[$from]] + $kept;
        }

        return $kept;
    }

    private function prompt(array $lines, int $from, int $end, int $target, string $language, ?string $previous, bool $continued): string
    {
        $list = implode("\n", $lines);
        $low = (int) round($target * 0.6);
        $high = (int) round($target * 1.6);
        $lastIndex = $end - 1;
        $context = $previous ? "The section before this passage is titled: \"{$previous}\".\n" : '';
        $opening = $continued
            ? "The passage continues a section that began earlier, so paragraph {$from} is NOT a section start; do not list it."
            : "Paragraph {$from} starts a section: list it first, with its title.";

        return <<<PROMPT
        You divide a long chapter of a book into thematic sections, so that readers and editors can navigate it.
        Below is a passage of the chapter, one paragraph per line as [paragraph number|word count] text.
        Long paragraphs are shortened with "…".

        Find the points where the topic, scene, time, place or line of argument clearly changes, and start a new section there.
        - Aim for sections of about {$target} words (between {$low} and {$high}); use the word counts to judge.
          Follow the natural breaks of the text rather than cutting at an exact length.
        - A section starts at the first paragraph of the new topic. Never start one in the middle of a dialogue exchange or a list.
        - {$opening}
        - Give every section a short descriptive title in {$language} (at most 70 characters) that says what it is about,
          e.g. names of people, events or ideas. No numbering, no "Section" label, no quotations, no opinions.
        {$context}
        Passage:
        {$list}

        Reply with JSON only, no code fences: an array of objects {"start": <paragraph number>, "title": "<title>"} in text order,
        using only paragraph numbers from {$from} to {$lastIndex}.
        PROMPT;
    }

    /** مخطط جواب النموذج المحلي: عدد الأقسام وأرقامها وطول العناوين محدودة */
    private function schema(int $from, int $end, int $max): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'sections' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => $max,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'start' => ['type' => 'integer', 'minimum' => $from, 'maximum' => $end - 1],
                            'title' => ['type' => 'string', 'maxLength' => 120],
                        ],
                        'required' => ['start', 'title'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['sections'],
            'additionalProperties' => false,
        ];
    }

    /** مصفوفة JSON من جواب نصي (قد تحيط بها أسوار ```json)، أو null */
    private function decode(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
        $start = strpos($text, '[');
        $end = strrpos($text, ']');
        $data = ($start !== false && $end !== false) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        return is_array($data) ? $data : null;
    }

    private function words(string $text): int
    {
        $text = trim($text);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text));
    }
}
