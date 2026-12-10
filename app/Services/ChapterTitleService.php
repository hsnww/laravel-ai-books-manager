<?php

namespace App\Services;

use RuntimeException;

/**
 * يقترح عناوين وصفية لفصول كتاب مستورد، بدل العناوين العامة مثل "Chapter One" أو "Scene II"،
 * ليعرف المدير محتوى كل ملف من اسمه. يُرسل للنموذج عنوان كل فصل وبداية نصه فقط (لا الفصل كاملًا)،
 * فتكلفة الطلب ضئيلة.
 */
class ChapterTitleService
{
    /** عدد الفصول في كل طلب (Gemini وClaude): دفعة كبيرة قد تبلغ سقف المخرج مع توكنات التفكير */
    private const BATCH = 40;

    /** النموذج المحلي: دفعات صغيرة، فهو قد يدخل في تكرار أو يخترع فصولًا في الأجوبة الطويلة */
    private const LOCAL_BATCH = 10;

    /** أقصى انتظار (ثوانٍ) لجهاز المعالجة عبر المرحّل لكل دفعة */
    private const LOCAL_WAIT = 240;

    /** حد زمني للعملية كلها (ثوانٍ): بعده نعيد ما تم ويبقى الباقي بعناوينه الحالية */
    private const TIME_LIMIT = 600;

    /** عدد الفصول التي لم يُقترح لها عنوان في آخر عملية (دفعات فشلت) */
    public int $missing = 0;

    /** طول المقتطف المرسل من بداية كل فصل */
    private const EXCERPT = 600;

    public function __construct(private AiProcessorService $ai)
    {
    }

    /**
     * @param  array<int, array{t: string, h: ?int, s: bool}>  $paragraphs  فقرات الملف
     * @param  array<int, array{start: int, title: string}>  $parts  الفصول بترتيب النص
     * @return array<int, string> رقم فقرة البداية ← العنوان المقترح
     */
    public function suggest(array $paragraphs, array $parts, string $language, ?string $provider = null): array
    {
        $items = [];
        foreach ($parts as $n => $part) {
            $end = $parts[$n + 1]['start'] ?? count($paragraphs);
            $items[] = [
                'key' => $part['start'],
                'current' => $part['title'],
                'excerpt' => $this->excerpt($paragraphs, $part['start'], $end),
            ];
        }

        return $this->titles($items, $language, $provider);
    }

    /**
     * عناوين لملفات الفصول الحالية (صفحة ملفات الكتاب)
     *
     * @return array<string, string> اسم الملف ← العنوان المقترح
     */
    public function suggestForFiles(string $bookIdentify, ChapterFilesService $files, string $language, ?string $provider = null): array
    {
        $items = array_map(fn ($f) => [
            'key' => $f['file'],
            'current' => $f['title'],
            'excerpt' => $files->excerpt($bookIdentify, $f['file'], self::EXCERPT),
        ], $files->files($bookIdentify));

        return $this->titles($items, $language, $provider);
    }

    /** عنوان مقترح لفصل واحد (صفحة «إدارة الفصل»): من بداية نصه أو ملخصه */
    public function suggestOne(string $current, string $excerpt, string $language, ?string $provider = null): ?string
    {
        $titles = $this->titles([['key' => 0, 'current' => $current, 'excerpt' => $excerpt]], $language, $provider);

        return $titles[0] ?? null;
    }

    /**
     * @param  array<int, array{key: int|string, current: string, excerpt: string}>  $items  بترتيب الكتاب
     * @return array<int|string, string>
     */
    private function titles(array $items, string $language, ?string $provider): array
    {
        $this->ai->useProvider($provider);
        $local = $provider === 'local';
        $deadline = microtime(true) + self::TIME_LIMIT;

        foreach ($items as $i => &$item) {
            $item['n'] = $i + 1;
        }
        unset($item);

        $titles = [];
        $previous = null; // آخر عنوان من الدفعة السابقة: سياق للتسلسل (الفصل الثاني ← مشاهده)
        // خطأ اتصال في منتصف العملية (الجهاز توقف، انتهت المهلة): نُبقي ما تم بدل أن يضيع كله
        try {
            foreach (array_chunk($items, $local ? self::LOCAL_BATCH : self::BATCH) as $batch) {
                if (microtime(true) > $deadline) {
                    break;
                }
                // جواب مقطوع أو غير مقروء: نقسم الدفعة نصفين ونعيد مرة واحدة، فلا تُفشل دفعةٌ العمليةَ كلها
                $byNumber = $this->batch($batch, $language, $previous, $local);
                if ($byNumber === null && count($batch) > 1) {
                    $byNumber = [];
                    foreach (array_chunk($batch, (int) ceil(count($batch) / 2)) as $half) {
                        $byNumber += $this->batch($half, $language, $previous, $local) ?? [];
                    }
                }
                foreach ($batch as $item) {
                    if (isset($byNumber[$item['n']])) {
                        $titles[$item['key']] = $byNumber[$item['n']];
                    }
                }
                $last = end($batch);
                $previous = $titles[$last['key']] ?? $last['current'];
            }

            // جولة أخيرة للفصول التي لم يُجب عنها (النموذج تخطاها أو فشلت دفعتها)، بدفعات صغيرة
            $rest = array_values(array_filter($items, fn ($i) => ! isset($titles[$i['key']])));
            foreach (array_chunk($rest, 5) as $batch) {
                if (count($rest) === count($items) || microtime(true) > $deadline) {
                    break; // لم ينجح شيء (عطل عام) أو انتهى الوقت
                }
                foreach ($this->batch($batch, $language, null, $local) ?? [] as $n => $title) {
                    $titles[$items[$n - 1]['key']] = $title;
                }
            }
        } catch (RuntimeException $e) {
            if ($titles === []) {
                throw $e;
            }
        }

        $this->missing = count($items) - count($titles);
        if ($titles === [] && $items !== []) {
            throw new RuntimeException(__('The AI reply could not be read. Try again.'));
        }

        return $titles;
    }

    /**
     * طلب دفعة واحدة. null: جواب مقطوع أو غير مقروء (يستحق إعادة بدفعة أصغر).
     * أخطاء الاتصال والإعداد تُرمى، فلا فائدة من الإعادة.
     *
     * @return array<int, string>|null رقم العنصر ← العنوان
     */
    private function batch(array $batch, string $language, ?string $previous, bool $local): ?array
    {
        $prompt = $this->prompt($batch, $language, $previous);

        if ($local) {
            $result = $this->ai->localJson($prompt, $this->schema($batch), 0.3, 80 * count($batch) + 300, self::LOCAL_WAIT);
            if (! $result['success']) {
                if (str_contains($result['error'], 'JSON') || str_contains($result['error'], 'LOCAL_AI_MAX_TOKENS')) {
                    return null;
                }
                throw new RuntimeException($result['error']);
            }
            $rows = $result['data']['titles'] ?? null;
        } else {
            $result = $this->ai->completeLight($prompt);
            if (! $result['success']) {
                if (str_contains($result['error'], 'الحد الأقصى')) {
                    return null;
                }
                throw new RuntimeException($result['error']);
            }
            $rows = $this->decode($result['text']);
        }

        if (! is_array($rows)) {
            return null;
        }
        // نقبل أرقام هذه الدفعة فقط (النموذج قد يخترع عناصر بعدها)
        $wanted = array_flip(array_column($batch, 'n'));

        return array_intersect_key($this->rows($rows), $wanted);
    }

    /** مخطط جواب النموذج المحلي لهذه الدفعة: عدد العناصر وطول العنوان محدودان، فلا يدور في تكرار */
    private function schema(array $batch): array
    {
        $numbers = array_column($batch, 'n');

        return [
            'type' => 'object',
            'properties' => [
                'titles' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => count($batch),
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'n' => ['type' => 'integer', 'minimum' => min($numbers), 'maximum' => max($numbers)],
                            'title' => ['type' => 'string', 'maxLength' => 120],
                        ],
                        'required' => ['n', 'title'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['titles'],
            'additionalProperties' => false,
        ];
    }

    /** بداية نص الفصل بعد سطر عنوانه */
    private function excerpt(array $paragraphs, int $start, int $end): string
    {
        $text = '';
        for ($i = $start; $i < $end && mb_strlen($text) < self::EXCERPT; $i++) {
            $text .= ($text === '' ? '' : "\n") . $paragraphs[$i]['t'];
        }

        return mb_strlen($text) > self::EXCERPT ? mb_substr($text, 0, self::EXCERPT) . '…' : $text;
    }

    private function prompt(array $batch, string $language, ?string $previous): string
    {
        $list = collect($batch)->map(fn ($i) => json_encode([
            'n' => $i['n'],
            'heading' => $i['current'],
            'excerpt' => $i['excerpt'],
        ], JSON_UNESCAPED_UNICODE))->implode("\n");

        $context = $previous ? "The chapter just before this list is titled: \"{$previous}\".\n" : '';

        return <<<PROMPT
        You name the chapter files of a book so that an editor can tell what each file contains from its name alone.
        For each item you get its current heading and the beginning of its text.

        Write a short title in {$language} (at most 70 characters) for every item:
        - Start with the structural label when the text has one (Chapter 3, Act II, Scene II, Part One…), translated into {$language},
          then a dash and a brief description of what happens or what is discussed, e.g. "Act I, Scene II — Claudius's court".
          Look for the label in the first lines of the excerpt as well as in the heading; the heading may be a description that lacks it.
        - If the item is a sub-unit such as "Scene II", include its parent unit from the preceding items (e.g. "Act III, Scene II").
        - If the current heading is already a good description, keep its meaning (translated) after the label.
        - Front matter or back matter (title page, imprint, contents, colophon, licence) gets a plain label such as "Imprint" or "Table of contents".
        - Describe; do not quote long passages and do not add opinions.
        {$context}
        Items, one JSON object per line:
        {$list}

        Reply with JSON only, no code fences: an array of objects {"n": <number>, "title": "<title>"} covering every item.
        PROMPT;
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

    /** @return array<int, string> */
    private function rows(array $data): array
    {
        $titles = [];
        foreach ($data as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if (isset($row['n']) && $title !== '') {
                $titles[(int) $row['n']] = mb_substr($title, 0, 200);
            }
        }

        return $titles;
    }
}
