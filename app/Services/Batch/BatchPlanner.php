<?php

namespace App\Services\Batch;

use App\Models\Book;
use App\Models\ProcessingRun;
use App\Services\BookOutputsService;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use App\Services\ProcessedFilesService;
use App\Support\XThreadRules;
use Illuminate\Support\Facades\DB;

/**
 * يبني مهام التشغيلة ويقدّر تكلفتها قبل البدء:
 *   أ) من نص الكتاب باللغة الأساسية: أنواع الفصول، وأنواع "بداية الكتاب".
 *   ب) من ملخصات الفصول باللغة الأساسية: دليل القراءة ومقال الكتاب (بعد اكتمال الملخصات).
 *   ج) لكل لغة إضافية: ترجمة المُخرج الأساسي (تعتمد على مهمته).
 * الترجمة والتحسين نصان كاملان، فيُعالجان من نص الفصل لكل لغة مباشرة.
 */
class BatchPlanner
{
    /** لكل فصل، والإضافية تُترجم من الأساسية */
    public const CHAPTER_TYPES = ['summarize', 'improve_format', 'blog_article', 'x_thread', 'glossary'];

    /** لكل فصل ولكل لغة من نص الفصل (الناتج نص كامل؛ ترجمته لا توفر شيئًا) */
    public const FULL_TEXT_TYPES = ['translate', 'enhance'];

    /** من بداية الكتاب */
    public const OPENING_TYPES = ['extract_info', 'audience'];

    /** من ملخصات الفصول */
    public const SUMMARY_TYPES = ['reading_guide', 'book_article'];

    /** تقدير توكنات المخرج لكل نوع (المدخل يُحسب من حجم النص) */
    private const OUTPUT_TOKENS = [
        'summarize' => 700, 'improve_format' => 600, 'blog_article' => 1600, 'x_thread' => 700, 'glossary' => 900,
        'extract_info' => 500, 'audience' => 600, 'reading_guide' => 1800, 'book_article' => 1800,
    ];

    /**
     * أقل نص فصل يستحق ملخصًا أو نقاطًا أو مقالًا (صفحة الغلاف أو الإهداء أقصر). ما دونه يُتخطى مع ترجماته:
     * النموذج إما يعتذر لغياب النص فتفشل المهمة وترجماتها، أو يكتب من معرفته العامة لا من الفصل.
     */
    public const MIN_CHAPTER_CHARS = 300;

    /** في أول الكتاب (الملفات 1–3) يُعد الملف القصير صفحة تمهيدية (غلاف، عنوان، حقوق) فيُتخطى حتى هذا الطول */
    public const FRONT_MATTER_CHARS = 600;

    private const FRONT_MATTER_FILES = 3;

    /** أقل طول يستحق المعالجة لهذا الملف: أعلى في صفحات أول الكتاب */
    public static function minChars(string $file): int
    {
        return preg_match('/^(\d+)/', basename($file), $m) && (int) $m[1] >= 1 && (int) $m[1] <= self::FRONT_MATTER_FILES
            ? self::FRONT_MATTER_CHARS : self::MIN_CHAPTER_CHARS;
    }

    /** توجيه النموذج وقواعد الحقوق تقريبًا */
    private const PROMPT_TOKENS = 800;

    /**
     * توكنات "التفكير" التي يحسبها المزوّد مخرجات مدفوعة (قيست في التشغيلة الأولى: 1000-2300 لكل طلب
     * بالتفكير الافتراضي). الترجمة تُرسل بتفكير منخفض.
     */
    private const THINKING_TOKENS = 1500;

    private const THINKING_TOKENS_LOW = 300;

    /** خيارات سلسلة X في التخطيط الجاري (لتقدير مخرجها) */
    private ?array $thread = null;

    private int $threadChapters = 0;

    public function __construct(
        private InputBuilder $inputs,
        private ChapterFilesService $files,
        private ProcessedFilesService $processed,
        private BookSiteService $site,
    ) {
    }

    public static function allTypes(): array
    {
        return array_merge(self::CHAPTER_TYPES, self::FULL_TEXT_TYPES, self::OPENING_TYPES, self::SUMMARY_TYPES);
    }

    /**
     * @param  array{types: array, primary_language: string, languages: array, files: ?array, skip_existing: bool, provider: string}  $o
     * @return array{tasks: array, estimate: array}
     */
    public function plan(Book $book, array $o): array
    {
        $primary = $o['primary_language'];
        $extra = array_values(array_diff(array_unique($o['languages']), [$primary]));
        $types = array_values(array_intersect(self::allTypes(), $o['types']));
        $chapters = $this->chapters($book, $o['files']);
        $skip = (bool) $o['skip_existing'];
        $map = $this->processed->map($book);
        // سلسلة X: لكل فصل سلسلة (chapter)، أو سلسلة واحدة للكتاب بتغريدة لكل فصل من ملخصاتها (per_chapter)
        $this->thread = XThreadRules::normalize($o['x_thread'] ?? null);
        $this->threadChapters = count($chapters);
        $threadPerChapter = in_array('x_thread', $types, true) && $this->thread['mode'] === 'per_chapter';

        $tasks = [];
        $add = function (array $t) use (&$tasks) {
            $t['key'] = count($tasks);
            $tasks[] = $t;

            return $t['key'];
        };
        // مهمة أساسية ثم ترجماتها إلى اللغات الإضافية
        $withTranslations = function (array $primaryTask, bool $exists, callable $existsIn) use ($add, $extra, $skip) {
            // الفصل بلا نص كافٍ، أو صفحة فهرس/محتويات: يُتخطى هو وترجماته (لا مصدر لها)
            $contents = (bool) ($primaryTask['contents'] ?? false);
            if ($tooShort = ($primaryTask['input_kind'] === 'chapter' && ($contents || $primaryTask['chars'] < self::minChars($primaryTask['original_file'])))) {
                $primaryTask = ['skipped' => true, 'too_short' => ! $contents] + $primaryTask;
            }
            // الأساسية الموجودة تُسجل متخطاة، وتبقى مصدر ترجماتها (يُعدّ "متخطى" اعتمادًا مكتملًا)
            $key = $add(($exists && $skip) ? ['skipped' => true] + $primaryTask : $primaryTask);
            foreach ($extra as $lang) {
                $t = ['type' => $primaryTask['type'], 'language' => $lang, 'input_kind' => 'translate_of',
                    'original_file' => $primaryTask['original_file'], 'input_files' => $primaryTask['input_files'] ?? null,
                    'depends_key' => $key, 'chars' => 0, 'source_type' => $primaryTask['type']];
                $add(match (true) {
                    $tooShort => ['skipped' => true, 'too_short' => ! $contents, 'contents' => $contents] + $t,
                    $skip && $existsIn($lang) => ['skipped' => true] + $t,
                    default => $t,
                });
            }
        };

        // أ) أنواع الفصول (الأساسية + ترجماتها)
        foreach (array_intersect($types, self::CHAPTER_TYPES) as $type) {
            if ($type === 'x_thread' && $threadPerChapter) {
                continue; // من الملخصات أدناه
            }
            foreach ($chapters as $file) {
                $text = $this->inputs->chapter($book, $file);
                $withTranslations(
                    ['type' => $type, 'language' => $primary, 'input_kind' => 'chapter', 'original_file' => $file, 'chars' => mb_strlen($text),
                        'contents' => self::isContentsPage($file, $text)],
                    $this->exists($book, $type, $file, $primary),
                    fn ($lang) => $this->exists($book, $type, $file, $lang),
                );
            }
        }

        // أ) ترجمة/تحسين النص الكامل: لكل لغة من نص الفصل
        foreach (array_intersect($types, self::FULL_TEXT_TYPES) as $type) {
            foreach ($chapters as $file) {
                $len = mb_strlen($this->inputs->chapter($book, $file));
                foreach (array_merge([$primary], $extra) as $lang) {
                    $t = ['type' => $type, 'language' => $lang, 'input_kind' => 'chapter', 'original_file' => $file, 'chars' => $len];
                    $add($skip && $this->exists($book, $type, $file, $lang) ? ['skipped' => true] + $t : $t);
                }
            }
        }

        // أ) من بداية الكتاب
        $opening = $this->inputs->openingFiles($book, $chapters);
        $openingChars = mb_strlen($this->inputs->opening($book, $opening));
        foreach (array_intersect($types, self::OPENING_TYPES) as $type) {
            $withTranslations(
                ['type' => $type, 'language' => $primary, 'input_kind' => 'opening', 'original_file' => InputBuilder::mergedName($opening),
                    'input_files' => $opening, 'chars' => $openingChars],
                $this->bookLevelExists($book, $map, $type, $primary),
                fn ($lang) => $this->bookLevelExists($book, $map, $type, $lang),
            );
        }

        // ب) من الملخصات: تُضاف الملخصات الناقصة باللغة الأساسية تلقائيًا
        $summaryTypes = array_values(array_intersect($types, self::SUMMARY_TYPES));
        if ($threadPerChapter) {
            $summaryTypes[] = 'x_thread';
        }
        if ($summaryTypes) {
            $plannedSummaries = collect($tasks)->where('type', 'summarize')->where('language', $primary)
                ->where('input_kind', 'chapter')->reject(fn ($t) => $t['skipped'] ?? false)->pluck('original_file')->all();
            $summaryChars = 0;
            foreach ($chapters as $file) {
                if ($this->inputs->hasSummary($book, $file, $primary)) {
                    $summaryChars += (int) DB::table('summarized_texts')->where('book_id', $book->id)->where('original_file', $file)
                        ->selectRaw('MAX(CHAR_LENGTH(summarized_text)) as l')->value('l');
                    continue;
                }
                $text = $this->inputs->chapter($book, $file);
                $len = mb_strlen($text);
                if ($len < self::minChars($file) || self::isContentsPage($file, $text)) {
                    continue; // لا ملخص لصفحة الغلاف والفهرس وأمثالهما
                }
                $summaryChars += self::OUTPUT_TOKENS['summarize'] * 3;
                if (! in_array($file, $plannedSummaries, true)) {
                    $add(['type' => 'summarize', 'language' => $primary, 'input_kind' => 'chapter', 'original_file' => $file,
                        'chars' => $len, 'auto' => true]);
                }
            }
            $merged = InputBuilder::mergedName($chapters);
            foreach ($summaryTypes as $type) {
                $exists = $type === 'x_thread'
                    ? fn ($lang) => $this->exists($book, 'x_thread', $merged, $lang) // سلسلة هذه الفصول بعينها
                    : fn ($lang) => $this->bookLevelExists($book, $map, $type, $lang);
                $withTranslations(
                    ['type' => $type, 'language' => $primary, 'input_kind' => 'summaries', 'original_file' => $merged,
                        'input_files' => $chapters, 'chars' => $summaryChars],
                    $exists($primary),
                    $exists,
                );
            }
        }

        return ['tasks' => $tasks, 'estimate' => $this->estimate($tasks, $o['provider'])];
    }

    /**
     * صفحة فهرس أو محتويات أو كشّاف (لا محتوى يُلخص؛ النموذج يعتذر فتفشل المهمة وترجماتها):
     * من اسم الملف ("0036_الفهرس.txt"، "Contents")، أو من النص: أغلب أسطره عناوين قصيرة تنتهي برقم صفحة.
     */
    public static function isContentsPage(string $file, string $text): bool
    {
        $name = trim(preg_replace(['/\.txt$/iu', '/^\d+[_\-\s]*/u'], '', basename($file)), " _-\t");
        if (preg_match('/^(ال)?(فهرس|فهارس|محتويات)|^(table[\s_]+of[\s_]+)?contents$|^index$|^sommaire$|^(содержание|оглавление)$/iu', $name)) {
            return true;
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn ($l) => $l !== ''));
        if (count($lines) < 8) {
            return false;
        }
        $numbered = count(array_filter($lines, fn ($l) => mb_strlen($l) <= 120 && preg_match('/[\d٠-٩]+\s*$/u', $l)));

        return $numbered / count($lines) >= 0.6;
    }

    /** ينشئ التشغيلة ومهامها (المتخطاة تُسجل "skipped" للشفافية) */
    public function create(Book $book, array $o, ?int $userId): ProcessingRun
    {
        $plan = $this->plan($book, $o);

        return DB::transaction(function () use ($book, $o, $plan, $userId) {
            $run = ProcessingRun::create([
                'book_id' => $book->id, 'provider' => $o['provider'], 'types' => $o['types'],
                'primary_language' => $o['primary_language'],
                'languages' => array_values(array_diff($o['languages'], [$o['primary_language']])),
                'files' => $o['files'], 'skip_existing' => $o['skip_existing'], 'status' => 'queued',
                'options' => in_array('x_thread', $o['types'], true) ? ['x_thread' => XThreadRules::normalize($o['x_thread'] ?? null)] : null,
                'estimated_cost' => $plan['estimate']['cost'], 'created_by' => $userId,
            ]);

            $ids = [];
            foreach ($plan['tasks'] as $t) {
                $ids[$t['key']] = $run->tasks()->create([
                    'type' => $t['type'], 'language' => $t['language'], 'input_kind' => $t['input_kind'],
                    'original_file' => $t['original_file'], 'input_files' => $t['input_files'] ?? null,
                    'depends_on' => isset($t['depends_key']) ? ($ids[$t['depends_key']] ?? null) : null,
                    'status' => ($t['skipped'] ?? false) ? 'skipped' : 'pending',
                    'error' => match (true) {
                        $t['contents'] ?? false => __('Table of contents or index: nothing to summarize'),
                        $t['too_short'] ?? false => __('No text to process (chapter too short)'),
                        $t['skipped'] ?? false => __('Already processed'),
                        default => null,
                    },
                ])->id;
            }
            $run->update(['tasks_total' => count($plan['tasks'])]);

            return $run;
        });
    }

    /** @return array{calls: int, skipped: int, too_short: int, input_tokens: int, output_tokens: int, cost: float, seconds: ?int, by_type: array, auto_summaries: int} */
    public function estimate(array $tasks, string $provider): array
    {
        [$inPrice, $outPrice] = self::prices($provider);
        // النموذج المحلي لا "يفكر" (reasoning_effort=none)
        $thinking = $provider === 'local' ? 0 : self::THINKING_TOKENS;
        $thinkingLow = $provider === 'local' ? 0 : self::THINKING_TOKENS_LOW;
        $byKey = collect($tasks)->keyBy('key');
        $in = $out = $calls = $skipped = $auto = $tooShort = 0;
        $byType = [];

        foreach ($tasks as $t) {
            if ($t['too_short'] ?? false) {
                $tooShort++;
                continue;
            }
            if ($t['skipped'] ?? false) {
                $skipped++;
                continue;
            }
            $calls++;
            $auto += (int) ($t['auto'] ?? false);
            $o = $this->outputTokens($t['type'], $t['chars']);
            if ($t['input_kind'] === 'translate_of') {
                // المدخل = المُخرج الأساسي، والمخرج بحجمه تقريبًا
                $source = $byKey[$t['depends_key']] ?? $t;
                $o = $this->outputTokens($t['type'], $source['chars'] ?? 0);
                $i = $o + 300;
                $o = (int) ($o * 1.1) + $thinkingLow;
            } else {
                $i = $this->tokens($t['chars']) + self::PROMPT_TOKENS;
                $o += $thinking;
                if ($t['type'] === 'extract_info') { // طلب ثانٍ لاستخراج الحقول
                    $i += 1400;
                    $o += 500 + $thinking;
                    $calls++;
                }
            }
            $in += $i;
            $out += $o;
            $byType[$t['type']][$t['language']] = ($byType[$t['type']][$t['language']] ?? 0) + 1;
        }

        return [
            'calls' => $calls, 'skipped' => $skipped, 'too_short' => $tooShort, 'auto_summaries' => $auto,
            'input_tokens' => $in, 'output_tokens' => $out,
            'cost' => round($in / 1e6 * $inPrice + $out / 1e6 * $outPrice, 4),
            // الزمن على الجهاز المحلي: التوليد هو الأبطأ (القراءة أسرع منه بنحو 15 ضعفًا)
            'seconds' => $provider === 'local'
                ? (int) ceil($out / max(1.0, (float) config('services.local_ai.tokens_per_second')) + $in / 1000)
                : null,
            'by_type' => $byType,
        ];
    }

    /** [سعر المدخل، سعر المخرج] بالدولار لكل مليون توكن للنموذج المضبوط */
    public static function prices(string $provider): array
    {
        $model = match ($provider) {
            'claude' => config('services.anthropic.model'),
            'local' => config('services.local_ai.model'),
            default => config('services.gemini.model'),
        };
        $prices = config('services.ai.prices', []);

        return $prices[$model] ?? $prices[$provider] ?? [1.0, 5.0];
    }

    public static function cost(string $provider, int $input, int $output): float
    {
        [$in, $out] = self::prices($provider);

        return round($input / 1e6 * $in + $output / 1e6 * $out, 5);
    }

    /** تقدير تقريبي: نحو 3.2 حرف لكل توكن (أقل للعربية والروسية، أكثر للإنجليزية) */
    private function tokens(int $chars): int
    {
        return (int) ceil($chars / 3.2);
    }

    private function outputTokens(string $type, int $chars): int
    {
        return match ($type) {
            'translate', 'enhance' => (int) ($this->tokens($chars) * 1.1),
            'summarize' => min(max((int) ($this->tokens($chars) * 0.12), 200), 900),
            'x_thread' => XThreadRules::outputTokens($this->thread, $this->threadChapters),
            default => self::OUTPUT_TOKENS[$type] ?? 800,
        };
    }

    /** الفصول المختارة بترتيب الكتاب (كلها إن لم يُحدد) */
    private function chapters(Book $book, ?array $selected): array
    {
        $all = array_column($this->files->files($book->book_identify), 'file');

        return $selected ? array_values(array_intersect($all, $selected)) : $all;
    }

    /** مُخرج فصل بعينه (مطابقة تامة لاسم الملف) بهذه اللغة */
    private function exists(Book $book, string $type, string $file, string $language): bool
    {
        [$table, , $langColumn, $extraType] = BookOutputsService::KINDS[InputBuilder::OUTPUT_KIND[$type]];

        return DB::table($table)->where('book_id', $book->id)->where('original_file', $file)
            ->when($extraType, fn ($q) => $q->where('type', $extraType))
            ->pluck($langColumn)
            ->contains(fn ($l) => $this->site->normalizeLanguage($l) === $language);
    }

    /** مُخرج على مستوى الكتاب بهذه اللغة */
    private function bookLevelExists(Book $book, array $map, string $type, string $language): bool
    {
        if ($type === 'extract_info') {
            // معلومات حقيقية بهذه اللغة (لا العنوان المؤقت)
            return $book->bookInfos()->get()->contains(fn ($i) => $this->site->normalizeLanguage($i->language) === $language
                && ! in_array(trim($i->title), ['', 'كتاب بدون عنوان'], true) && trim((string) $i->book_summary) !== '');
        }
        $stored = $type === 'book_article' ? 'blog_article' : $type;

        return in_array($language, $map['book'][$stored] ?? [], true);
    }
}
