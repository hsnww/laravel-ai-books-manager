<?php

namespace App\Services;

use App\Http\Controllers\BookBatchController;
use App\Jobs\ReindexBookJob;
use App\Models\Book;
use App\Models\ProcessingRun;
use App\Services\Batch\BatchPlanner;
use App\Services\Batch\BatchRunner;
use App\Support\PageCache;
use App\Support\XThreadRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * إعادة تقسيم فصول كتاب معالَج: مخرجات المعالجة كلها (ملخصات، ترجمات، تحسين، نقاط، مقالات،
 * سلاسل، أدلة...) بُنيت على الفصول القديمة، فلا تصح للجديدة: تبقى ملتصقة باسم ملف أُعيد استعماله
 * (الجزء الأول يأخذ اسم الفصل القديم فيظهر فيه نص الفصل كله وتتخطاه المعالجة)، أو تظهر فصلًا شبحًا.
 *
 * لذلك: تحذير المستخدم بما سيُحذف، ثم بعد التقسيم نسخة احتياطية (JSON بجانب نسخة الملفات)
 * وحذف المخرجات، ثم تشغيلة معالجة جديدة بالأنواع واللغات التي كانت للكتاب على الفصول الجديدة.
 * معلومات الكتاب (books_info) وسجل المعالجة لا يُحذفان: لا يتعلقان بتقسيم الفصول.
 */
class OutputsResetService
{
    /** جداول المخرجات المرتبطة بالفصول (كلها تُحذف عند إعادة التقسيم) */
    public const TABLES = [
        'summarized_texts', 'translated_texts', 'enhanced_texts', 'formatting_improved_texts',
        'blog_articles', 'book_extras',
    ];

    /** النوع الذي ينتج كل جدول (book_extras: من عمود type، blog_articles: مقال فصل أو كتاب) */
    private const TABLE_TYPES = [
        'summarized_texts' => 'summarize', 'translated_texts' => 'translate',
        'enhanced_texts' => 'enhance', 'formatting_improved_texts' => 'improve_format',
    ];

    public function __construct(
        private BookSiteService $site,
        private AiProcessorService $ai,
        private BatchPlanner $planner,
        private BatchRunner $runner,
    ) {
    }

    public function count(Book $book): int
    {
        if (! $book->exists) {
            return 0;
        }

        return collect(self::TABLES)->sum(fn ($t) => DB::table($t)->where('book_id', $book->id)->count());
    }

    /**
     * يرد 409 بنافذة التحذير إن كان للكتاب مخرجات ولم يؤكد المستخدم حذفها، وإلا null.
     * التأكيد: reset.confirmed = true (مع خيارات إعادة المعالجة).
     */
    public function guard(Request $request, Book $book): ?JsonResponse
    {
        if ($this->count($book) === 0 || $request->boolean('reset.confirmed')) {
            return null;
        }
        if ($active = $this->activeRun($book)) {
            return response()->json(['success' => false, 'message' => $this->activeMessage($book, $active)], 409);
        }

        return response()->json(['success' => false, 'needs_reset' => true, 'reset' => $this->confirmation($book)], 409);
    }

    /** يمنع التقسيم أثناء معالجة دفعية للكتاب: مهامها تكتب مخرجات للفصول القديمة */
    public function assertIdle(Book $book): void
    {
        if ($book->exists && ($active = $this->activeRun($book))) {
            throw new RuntimeException($this->activeMessage($book, $active));
        }
    }

    /** ما تعرضه نافذة التحذير: عدد ما سيُحذف حسب نوعه، وخيارات إعادة المعالجة المقترحة */
    public function confirmation(Book $book): array
    {
        $plan = $this->plan($book);
        $labels = BookOutputsService::labels();
        $byKind = [];
        foreach (BookOutputsService::KINDS as $kind => [$table, , , $extraType]) {
            $n = DB::table($table)->where('book_id', $book->id)->when($extraType, fn ($q) => $q->where('type', $extraType))->count();
            if ($n) {
                $byKind[$labels[$kind] ?? $kind] = $n;
            }
        }

        return [
            'outputs' => $this->count($book),
            'by_kind' => $byKind,
            'types' => $plan['types'],
            'languages' => $plan['languages'],
            'primary_language' => $plan['primary_language'],
            'provider' => $plan['provider'],
            'type_labels' => collect(BookBatchController::typeLabels())->except('extract_info')->all(),
            'language_labels' => $this->site->knownLanguages(),
            'providers' => collect($this->ai->providers())->filter(fn ($p) => $p['available'])
                ->map(fn ($p) => $p['label'] . (($p['online'] ?? null) === false ? ' — ' . __('device offline') : ''))->all(),
        ];
    }

    /**
     * ما كان للكتاب من معالجة: الأنواع (من المخرجات الموجودة) واللغات، ومساعد آخر تشغيلة.
     *
     * @return array{types: array<int, string>, languages: array<int, string>, primary_language: string, provider: string, x_thread: ?array}
     */
    public function plan(Book $book): array
    {
        $types = [];
        $languages = [];
        $known = $this->site->knownLanguages();
        $note = function (string $type, ?string $language) use (&$types, &$languages, $known) {
            $types[$type] = true;
            $language = $this->site->normalizeLanguage($language);
            if ($language && isset($known[$language])) {
                $languages[$language] = true;
            }
        };

        foreach (self::TABLE_TYPES as $table => $type) {
            DB::table($table)->where('book_id', $book->id)->distinct()->pluck('target_language')->each(fn ($l) => $note($type, $l));
        }
        DB::table('blog_articles')->where('book_id', $book->id)->get(['original_file', 'target_language'])
            ->each(fn ($r) => $note($this->isBookLevel((string) $r->original_file) ? 'book_article' : 'blog_article', $r->target_language));
        DB::table('book_extras')->where('book_id', $book->id)->select('type', 'language')->distinct()->get()
            ->each(fn ($r) => in_array($r->type, BatchPlanner::allTypes(), true) ? $note($r->type, $r->language) : null);

        $last = ProcessingRun::where('book_id', $book->id)->latest('id')->first();
        $languages = array_keys($languages);
        $primary = match (true) {
            $last && in_array($last->primary_language, $languages, true) => $last->primary_language,
            in_array('Arabic', $languages, true) || $languages === [] => 'Arabic',
            default => $languages[0],
        };
        $available = array_keys(array_filter($this->ai->providers(), fn ($p) => $p['available']));
        $provider = $last && in_array($last->provider, $available, true) ? $last->provider : $this->ai->defaultProvider();

        return [
            // بترتيب صفحة المعالجة الدفعية
            'types' => array_values(array_intersect(BatchPlanner::allTypes(), array_keys($types))),
            'languages' => array_values(array_unique(array_merge([$primary], $languages))),
            'primary_language' => $primary,
            'provider' => $provider,
            'x_thread' => $last?->options['x_thread'] ?? null,
        ];
    }

    /**
     * خيارات إعادة المعالجة المؤكدة من النافذة (reset.*)، أو null إن لم يطلبها المستخدم.
     */
    public function reprocessOptions(Request $request, Book $book): ?array
    {
        if (! $request->boolean('reset.reprocess')) {
            return null;
        }
        $languages = array_keys($this->site->knownLanguages());
        $providers = array_keys(array_filter($this->ai->providers(), fn ($p) => $p['available']));
        $data = $request->validate([
            'reset.types' => ['required', 'array', 'min:1'],
            'reset.types.*' => [Rule::in(BatchPlanner::allTypes())],
            'reset.primary_language' => ['required', Rule::in($languages)],
            'reset.languages' => ['nullable', 'array'],
            'reset.languages.*' => [Rule::in($languages)],
            'reset.provider' => ['required', Rule::in($providers)],
        ])['reset'];

        return [
            'types' => array_values($data['types']),
            'primary_language' => $data['primary_language'],
            'languages' => array_values(array_unique(array_merge([$data['primary_language']], $data['languages'] ?? []))),
            'files' => null,
            'skip_existing' => false,
            'provider' => $data['provider'],
            'x_thread' => XThreadRules::normalize($this->plan($book)['x_thread']),
        ];
    }

    /**
     * يحفظ المخرجات في {$backupDir}/outputs_{table}.json ثم يحذفها. يعيد عدد المحذوف.
     */
    public function purge(Book $book, string $backupDir): int
    {
        if (! $book->exists) {
            return 0;
        }
        File::ensureDirectoryExists($backupDir);

        // النسخة أولًا (صفًا صفًا: ترجمات كتاب كامل قد تبلغ عشرات الميغابايت)
        foreach (self::TABLES as $table) {
            if (! DB::table($table)->where('book_id', $book->id)->exists()) {
                continue;
            }
            $path = "{$backupDir}/outputs_{$table}.json";
            $out = fopen($path, 'wb');
            if ($out === false) {
                throw new RuntimeException("Cannot write backup {$path}");
            }
            fwrite($out, '[');
            $first = true;
            foreach (DB::table($table)->where('book_id', $book->id)->orderBy('id')->lazyById(200) as $row) {
                fwrite($out, ($first ? "\n" : ",\n") . json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                $first = false;
            }
            fwrite($out, "\n]\n");
            fclose($out);
        }

        $deleted = DB::transaction(fn () => collect(self::TABLES)
            ->sum(fn ($t) => DB::table($t)->where('book_id', $book->id)->delete()));

        // الحذف بالاستعلام لا يطلق أحداث النماذج: الفهرس والصفحات المخزنة والخريطة يدويًا
        ReindexBookJob::schedule($book->id);
        PageCache::bumpBook($book->id);
        Cache::forget('sitemap.xml');

        return $deleted;
    }

    /** تشغيلة معالجة جديدة على الفصول الحالية */
    public function reprocess(Book $book, array $options, ?int $userId): ProcessingRun
    {
        $run = $this->planner->create($book, $options, $userId);
        $this->runner->start($run);

        return $run;
    }

    /**
     * بعد تقسيم مؤكد: نسخ وحذف، ثم المعالجة إن طُلبت. يعيد نص الرسالة الإضافي ورابط التشغيلة.
     *
     * @return array{message: string, run_url: ?string}
     */
    public function afterSplit(Book $book, string $backupDir, ?array $reprocess, ?int $userId): array
    {
        $deleted = $this->purge($book, $backupDir);
        $message = $deleted ? __(':count old processing outputs were deleted (a copy was saved in the backup folder).', ['count' => $deleted]) : '';
        if (! $reprocess) {
            return ['message' => $message, 'run_url' => null];
        }

        try {
            $run = $this->reprocess($book, $reprocess, $userId);
        } catch (RuntimeException $e) {
            return ['message' => trim($message . ' ' . __('Reprocessing could not start: :error', ['error' => $e->getMessage()])), 'run_url' => null];
        }

        return [
            'message' => trim($message . ' ' . __('Reprocessing of the new chapters has started (:count tasks).', ['count' => $run->tasks_total])),
            'run_url' => route('book-batch.run', [$book->book_identify, $run->id]),
        ];
    }

    private function activeRun(Book $book): ?ProcessingRun
    {
        return ProcessingRun::where('book_id', $book->id)->whereIn('status', ['queued', 'running', 'paused'])->latest('id')->first();
    }

    private function activeMessage(Book $book, ProcessingRun $run): string
    {
        return __('This book is being processed right now (run #:id). Wait for it to finish or cancel it, then split the chapters.', ['id' => $run->id]);
    }

    /** مقال الكتاب: مدمج من أكثر من فصل (المدمج من فصل واحد مقال فصل) */
    private function isBookLevel(string $file): bool
    {
        if (! str_starts_with($file, 'merged_files_')) {
            return false;
        }
        preg_match_all('/(\d{1,4}_.+?\.txt)(?=_\d{1,4}_|$)/u', substr($file, strlen('merged_files_')), $m);

        return count($m[1]) !== 1;
    }
}
