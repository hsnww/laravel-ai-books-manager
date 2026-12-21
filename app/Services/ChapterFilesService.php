<?php

namespace App\Services;

use App\Models\Book;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * ملفات فصول الكتاب الحالية (extracted_texts/{book}/*.txt): هي ما يعمل عليه المعالج الذكي
 * وموقع الكتاب، أيًّا كانت طريقة إنشائها (استخراج PDF، استيراد نص، تقسيم يدوي بـ #####).
 *
 * إعادة التسمية تُبقي رقم الفصل وتحدّث كل مخرجات المعالجة المرتبطة باسم الملف،
 * فلا تنفصل الملخصات والترجمات عن فصولها.
 */
class ChapterFilesService
{
    /** الجداول التي تربط مخرجاتها بالفصل عبر original_file */
    public const LINKED_TABLES = [
        'summarized_texts', 'translated_texts', 'enhanced_texts', 'formatting_improved_texts',
        'blog_articles', 'book_extras', 'processing_history',
    ];

    /** طول بداية الملف (حروفًا وأرقامًا) المطلوب مطابقتها في النص الأصلي */
    private const MATCH_LENGTH = 150;

    public function __construct(private TextImportService $import)
    {
    }

    public function directory(string $bookIdentify): string
    {
        return Storage::disk('books')->path("extracted_texts/{$bookIdentify}");
    }

    /**
     * الملفات الحالية مرتبة برقم الفصل
     *
     * @return array<int, array{file: string, number: ?int, title: string}>
     */
    public function files(string $bookIdentify): array
    {
        $paths = glob($this->directory($bookIdentify) . '/*.txt') ?: [];
        $files = array_map(fn ($p) => basename($p), $paths);
        usort($files, fn ($a, $b) => [$this->number($a) ?? PHP_INT_MAX, $a] <=> [$this->number($b) ?? PHP_INT_MAX, $b]);

        return array_map(fn ($f) => ['file' => $f, 'number' => $this->number($f), 'title' => $this->title($f)], $files);
    }

    /** بداية نص الملف (للعناوين الذكية) */
    public function excerpt(string $bookIdentify, string $file, int $chars = 600): string
    {
        $text = trim((string) file_get_contents($this->path($bookIdentify, $file)));

        return mb_strlen($text) > $chars ? mb_substr($text, 0, $chars) . '…' : $text;
    }

    /**
     * يطابق ملفات الفصول الحالية مع فقرات الملف الأصلي، لتعرض صفحة الاستيراد التقسيم الحالي
     * (ومنه ما عُدّل يدويًا في صفحة الملفات) بدل الاقتراح الآلي.
     *
     * @param  array<int, array{t: string}>  $paragraphs
     * @return array{parts: array<int, array{start: int, title: string, file: string}>, matched: int, total: int}
     */
    public function locateIn(string $bookIdentify, array $paragraphs): array
    {
        $files = $this->files($bookIdentify);
        // بصمة كل فقرة كاملة؛ المقارنة تكون على بداية الملف كله (عدة أسطر) لا سطره الأول فقط،
        // وإلا طابق "Scene II" سطر الفهرس في أول الكتاب بدل بداية المشهد الحقيقية
        $norm = array_map(fn ($p) => $this->fingerprint($p['t'], null), $paragraphs);
        $count = count($norm);

        $parts = [];
        $from = 0;
        foreach ($files as $n => $f) {
            $head = $this->fingerprint($this->head($bookIdentify, $f['file']), self::MATCH_LENGTH);
            $found = null;
            if ($n === 0) {
                $found = 0; // الفصل الأول يبدأ دائمًا من أول النص
            } elseif ($head !== '') {
                for ($i = $from; $i < $count; $i++) {
                    if ($norm[$i] === '' || ! str_starts_with($head, mb_substr($norm[$i], 0, mb_strlen($head)))) {
                        continue;
                    }
                    // نصل فقرات متتالية حتى نغطي بداية الملف ثم نقارن
                    $stream = '';
                    for ($j = $i; $j < $count && mb_strlen($stream) < mb_strlen($head); $j++) {
                        $stream .= $norm[$j];
                    }
                    if (str_starts_with($stream, $head)) {
                        $found = $i;
                        break;
                    }
                }
            }
            if ($found === null) {
                continue;
            }
            $parts[] = ['start' => $found, 'title' => $f['title'], 'file' => $f['file']];
            $from = $found + 1;
        }

        return ['parts' => $parts, 'matched' => count($parts), 'total' => count($files)];
    }

    /** بداية الملف (بلا BOM ولا علامات تقسيم) للمطابقة */
    private function head(string $bookIdentify, string $file): string
    {
        $text = (string) file_get_contents($this->path($bookIdentify, $file), false, null, 0, 4000);
        // القراءة بالبايتات قد تقطع آخر حرف عربي أو روسي (بايتان)، فيصير النص UTF-8 غير صالح
        // وتعيد preg_replace فراغًا: كان نحو نصف الفصول لا يُطابَق، فتعرض الصفحة الاقتراح الأول بدل التقسيم المحفوظ
        $text = mb_strcut($text, 0, 3996, 'UTF-8');
        $text = preg_replace(['/^\xEF\xBB\xBF/', '/^\s*#{5,}\s*$/mu'], '', $text);

        return trim($text);
    }

    /** بصمة للمقارنة: الحروف والأرقام فقط، بأحرف صغيرة */
    private function fingerprint(string $text, ?int $length): string
    {
        $fp = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $text));

        return $length === null ? $fp : mb_substr($fp, 0, $length);
    }

    /** عدد مخرجات المعالجة المرتبطة بملفات الكتاب الحالية */
    public function linkedOutputs(Book $book): int
    {
        if (! $book->exists) {
            return 0;
        }

        return collect(self::LINKED_TABLES)
            ->reject(fn ($t) => $t === 'processing_history') // سجل، لا مُخرَج
            ->sum(fn ($t) => DB::table($t)->where('book_id', $book->id)->whereNotNull('original_file')->count());
    }

    /**
     * يعيد تسمية الملفات مع الإبقاء على رقم الفصل، ويحدّث روابط المخرجات.
     *
     * @param  array<string, string>  $titles  اسم الملف الحالي ← العنوان الجديد
     * @return array<string, string> الاسم القديم ← الاسم الجديد (للملفات التي تغيّرت فقط)
     */
    public function rename(Book $book, array $titles): array
    {
        $current = array_column($this->files($book->book_identify), 'file');
        $taken = array_flip($current);

        $plan = [];
        foreach ($titles as $old => $title) {
            $old = (string) $old;
            if (! in_array($old, $current, true)) {
                throw new RuntimeException(__('The file :file no longer exists. Reload the page.', ['file' => $old]));
            }
            $number = $this->number($old);
            $title = trim((string) $title);
            if ($number === null || $title === '') {
                continue;
            }

            $new = $this->import->fileName($number, $title);
            if ($new === $old) {
                continue;
            }
            // اسم مأخوذ (نادر: عنوانان متطابقان لنفس الرقم) ← لاحقة رقمية
            for ($i = 2; isset($taken[$new]) && $new !== $old; $i++) {
                $new = $this->import->fileName($number, "{$title} {$i}");
            }

            unset($taken[$old]);
            $taken[$new] = true;
            $plan[$old] = $new;
        }

        return $this->apply($book, $plan);
    }

    /**
     * يستعيد عناوين الملفات التي قطّعتها التسمية القديمة (حروف مشكولة صارت "ف_ص_ل"):
     * يبحث في أول أسطر الفصل عن سطر تعطي التسمية القديمة منه اسم الملف نفسه بالضبط،
     * فهو العنوان الأصلي، ويعيده دون تشكيل. لا يقترح شيئًا لملف لا يجد له مطابقة.
     *
     * @return array{titles: array<string, string>, unresolved: int}
     */
    public function restoreTitles(string $bookIdentify): array
    {
        $titles = [];
        $unresolved = 0;

        foreach ($this->files($bookIdentify) as $f) {
            if ($f['number'] === null) {
                continue;
            }

            $handle = fopen($this->path($bookIdentify, $f['file']), 'r');
            $lines = [];
            while ($handle && count($lines) < 5 && ($line = fgets($handle, 4096)) !== false) {
                if (($line = trim($line)) !== '') {
                    $lines[] = $line;
                }
            }
            $handle && fclose($handle);

            $found = null;
            foreach ($lines as $line) {
                // "[فصل ...]" أو بقية منها: قوس مربع واحد في الطرفين فقط (الأقواس الداخلية جزء من العنوان)
                $line = trim(preg_replace(['/^\[/u', '/\]$/u'], '', $line));
                if ($line !== '' && $this->import->legacyFileName($f['number'], $line) === $f['file']) {
                    $found = trim(preg_replace('/\s+/u', ' ', TextImportService::stripArabicMarks($line)));
                    break;
                }
            }

            if ($found !== null && $this->import->fileName($f['number'], $found) !== $f['file']) {
                $titles[$f['file']] = $found;
            } elseif ($found === null && preg_match('/(?:^|_)(?:\p{L}_){3,}/u', preg_replace('/^\d+_/', '', $f['file']))) {
                $unresolved++; // يبدو مقطّعًا ولم نجد عنوانه في النص
            }
        }

        return ['titles' => $titles, 'unresolved' => $unresolved];
    }

    /**
     * ينفّذ خطة أسماء جاهزة (قديم ← جديد) على القرص ويحدّث روابط المخرجات.
     * تقبل السلاسل والتبديل (أ←ب، ب←ج) لأنها تمر بأسماء مؤقتة وتحدّث القاعدة دفعة واحدة.
     *
     * @param  array<string, string>  $plan
     * @return array<string, string>
     */
    public function apply(Book $book, array $plan): array
    {
        $dir = $this->directory($book->book_identify);
        $plan = array_filter($plan, fn ($new, $old) => $new !== $old, ARRAY_FILTER_USE_BOTH);
        if ($plan === []) {
            return [];
        }

        foreach ($plan as $old => $new) {
            if (basename($old) !== $old || basename($new) !== $new || ! is_file("{$dir}/{$old}")) {
                throw new RuntimeException(__('The file :file no longer exists. Reload the page.', ['file' => $old]));
            }
        }
        // لا نكتب فوق ملف قائم لا يشمله التغيير
        $moving = array_flip(array_keys($plan));
        foreach ($plan as $new) {
            if (is_file("{$dir}/{$new}") && ! isset($moving[$new])) {
                throw new RuntimeException(__('Could not rename :file.', ['file' => $new]));
            }
        }

        // الملفات أولًا عبر أسماء مؤقتة (تجنبًا لتبادل اسمين)، ثم الروابط في قاعدة البيانات؛
        // إن فشلت قاعدة البيانات تُعاد الملفات إلى أسمائها
        $temp = [];
        foreach ($plan as $old => $new) {
            $tmp = '.rename_' . bin2hex(random_bytes(6)) . '.tmp';
            if (! rename("{$dir}/{$old}", "{$dir}/{$tmp}")) {
                $this->rollback($dir, $temp, []);
                throw new RuntimeException(__('Could not rename :file.', ['file' => $old]));
            }
            $temp[$old] = $tmp;
        }
        $done = [];
        foreach ($plan as $old => $new) {
            rename("{$dir}/{$temp[$old]}", "{$dir}/{$new}");
            $done[$old] = $new;
        }

        try {
            DB::transaction(fn () => $this->relink($book, $plan));
        } catch (\Throwable $e) {
            $this->rollback($dir, [], $done);
            throw $e;
        }

        return $plan;
    }

    /**
     * يقسّم ملف فصل عند علامة (##### افتراضيًا) في مكانه من الكتاب:
     * الأجزاء تأخذ رقم الملف وما يليه، والفصول اللاحقة تُزاح بعدد الأجزاء الزائدة
     * مع تحديث روابط مخرجاتها والفصول المخفية. فلا تتداخل الأرقام ولا يختل الترتيب.
     *
     * @return array{parts: array<int, string>, shifted: int, stale: int, backup: string}
     */
    public function split(Book $book, string $file, string $marker = '#####'): array
    {
        $dir = $this->directory($book->book_identify);
        $path = $this->path($book->book_identify, $file);
        $marker = $marker === '' ? '#####' : $marker;

        $sections = array_values(array_filter(
            array_map('trim', explode($marker, (string) file_get_contents($path))),
            fn ($s) => $s !== ''
        ));
        if (count($sections) < 2) {
            throw new RuntimeException(__('No split marker (:marker) was found in this file.', ['marker' => $marker]));
        }

        $files = $this->files($book->book_identify);
        $numbers = array_filter(array_column($files, 'number'), fn ($n) => $n !== null);
        $n = $this->number($file) ?? (($numbers ? max($numbers) : 0) + 1);
        $shift = count($sections) - 1;

        // نسخة احتياطية من الملف قبل التقسيم
        $backup = "{$dir}/backup_split_" . date('Y-m-d_H-i-s');
        File::ensureDirectoryExists($backup);
        copy($path, "{$backup}/{$file}");

        // 1) إزاحة الفصول اللاحقة (مع روابط مخرجاتها)
        $plan = [];
        foreach ($files as $f) {
            if ($f['file'] !== $file && $f['number'] !== null && $f['number'] > $n) {
                $plan[$f['file']] = sprintf('%04d', $f['number'] + $shift) . substr($f['file'], strpos($f['file'], '_'));
            }
        }
        $this->apply($book, $plan);

        // 2) كتابة الأجزاء مكان الملف الأصلي
        unlink($path);
        $parts = [];
        foreach ($sections as $i => $text) {
            $title = mb_substr(trim(strtok($text, "\n")), 0, 120);
            $name = $this->import->fileName($n + $i, $title);
            for ($j = 2; is_file("{$dir}/{$name}"); $j++) {
                $name = $this->import->fileName($n + $i, "{$title} {$j}");
            }
            file_put_contents("{$dir}/{$name}", $text . "\n");
            $parts[] = $name;
        }

        // 3) الفصول المخفية تتبع الإزاحة؛ والفصل المقسوم إن كان مخفيًا تُخفى كل أجزائه
        if ($book->exists && $book->hidden_chapters) {
            $book->hidden_chapters = collect($book->hidden_chapters)
                ->flatMap(fn ($h) => $h > $n ? [$h + $shift] : ($h == $n ? range($n, $n + $shift) : [$h]))
                ->unique()->sort()->values()->all();
            $book->save();
        }

        // مخرجات الملف المقسوم تخص النص كاملًا قبل التقسيم: لا نربطها بجزء واحد
        $stale = ! $book->exists ? 0 : collect(self::LINKED_TABLES)->reject(fn ($t) => $t === 'processing_history')
            ->sum(fn ($t) => DB::table($t)->where('book_id', $book->id)
                ->where(fn ($q) => $q->where('original_file', $file)->orWhere('original_file', 'like', '%' . addcslashes($file, '%_\\') . '%'))
                ->count());

        return ['parts' => $parts, 'shifted' => count($plan), 'stale' => $stale, 'backup' => $backup];
    }

    /**
     * إعادة ترقيم (صفحة إعادة الترتيب): اسم الملف ← الرقم الجديد، مع روابط المخرجات والفصول المخفية
     *
     * @param  array<string, int>  $order
     */
    public function renumber(Book $book, array $order): array
    {
        $plan = [];
        $map = [];
        foreach ($order as $file => $number) {
            $file = (string) $file;
            $old = $this->number($file);
            $rest = $old === null ? '_' . preg_replace('/\.txt$/i', '', $file) . '.txt' : substr($file, strpos($file, '_'));
            $plan[$file] = sprintf('%04d', (int) $number) . $rest;
            if ($old !== null) {
                $map[$old] = (int) $number;
            }
        }
        // الأرقام النهائية لكل الملفات (المرسلة وغيرها) يجب ألا تتكرر
        $final = [];
        foreach ($this->files($book->book_identify) as $f) {
            $final[] = isset($order[$f['file']]) ? (int) $order[$f['file']] : $f['number'];
        }
        $final = array_filter($final, fn ($n) => $n !== null);
        if (count(array_unique($final)) !== count($final)) {
            throw new RuntimeException(__('Two chapters cannot have the same number.'));
        }

        $done = $this->apply($book, $plan);

        if ($book->exists && $book->hidden_chapters && $map) {
            $book->hidden_chapters = collect($book->hidden_chapters)->map(fn ($h) => $map[$h] ?? $h)->unique()->sort()->values()->all();
            $book->save();
        }

        return $done;
    }

    /** يحدّث original_file: الاسم المطابق، والأسماء المدمجة merged_files_... التي تحتويه */
    private function relink(Book $book, array $plan): void
    {
        if (! $book->exists) {
            return; // مجلد بلا سجل كتاب: لا مخرجات مرتبطة
        }

        // قراءة كل الصفوف المعنية أولًا ثم التحديث بالمعرّف: تمريرة واحدة، فلا تنتقل
        // مخرجات أ إلى ج في سلسلة إزاحة (أ←ب، ب←ج)
        foreach (self::LINKED_TABLES as $table) {
            DB::table($table)->where('book_id', $book->id)
                ->where(fn ($q) => $q->whereIn('original_file', array_keys($plan))->orWhere('original_file', 'like', 'merged_files_%'))
                ->get(['id', 'original_file'])
                ->each(function ($row) use ($table, $plan) {
                    $name = $plan[$row->original_file] ?? strtr($row->original_file, $plan);
                    if ($name !== $row->original_file) {
                        DB::table($table)->where('id', $row->id)->update(['original_file' => mb_substr($name, 0, 255)]);
                    }
                });
        }
    }

    private function rollback(string $dir, array $temp, array $done): void
    {
        foreach ($temp as $old => $tmp) {
            @rename("{$dir}/{$tmp}", "{$dir}/{$old}");
        }
        foreach ($done as $old => $new) {
            @rename("{$dir}/{$new}", "{$dir}/{$old}");
        }
    }

    private function path(string $bookIdentify, string $file): string
    {
        $file = basename($file);
        $path = $this->directory($bookIdentify) . '/' . $file;
        if (! str_ends_with($file, '.txt') || ! is_file($path)) {
            throw new RuntimeException(__('The file :file no longer exists. Reload the page.', ['file' => $file]));
        }

        return $path;
    }

    private function number(string $file): ?int
    {
        return preg_match('/^(\d+)_/', $file, $m) ? (int) $m[1] : null;
    }

    /** "0005_Scene_II.txt" ← "Scene II" */
    private function title(string $file): string
    {
        return trim(str_replace('_', ' ', preg_replace(['/^\d+_/', '/\.txt$/i'], '', $file)));
    }
}
