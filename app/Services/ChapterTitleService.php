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
    /** عدد الفصول في كل طلب للنموذج */
    private const BATCH = 60;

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

        foreach ($items as $i => &$item) {
            $item['n'] = $i + 1;
        }
        unset($item);

        $titles = [];
        $previous = null; // آخر عنوان من الدفعة السابقة: سياق للتسلسل (الفصل الثاني ← مشاهده)
        foreach (array_chunk($items, self::BATCH) as $batch) {
            $result = $this->ai->complete($this->prompt($batch, $language, $previous));
            if (! $result['success']) {
                throw new RuntimeException($result['error']);
            }

            $byNumber = $this->parse($result['text']);
            foreach ($batch as $item) {
                $title = $byNumber[$item['n']] ?? null;
                if ($title !== null) {
                    $titles[$item['key']] = $title;
                }
            }
            $last = end($batch);
            $previous = $titles[$last['key']] ?? $last['current'];
        }

        return $titles;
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

    /** @return array<int, string> */
    private function parse(string $text): array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
        $start = strpos($text, '[');
        $end = strrpos($text, ']');
        $data = ($start !== false && $end !== false) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        if (! is_array($data)) {
            throw new RuntimeException(__('The AI reply could not be read. Try again.'));
        }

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
