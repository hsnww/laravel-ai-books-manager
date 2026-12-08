<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\ProcessingRun;
use App\Services\AiProcessorService;
use App\Services\Batch\BatchPlanner;
use App\Services\Batch\BatchRunner;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use App\Support\XThreadRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** المعالجة الدفعية: اختيار الأنواع واللغات، تقدير التكلفة، التشغيل في الطابور، ومتابعة التقدم */
class BookBatchController extends Controller
{
    public function __construct(
        private BatchPlanner $planner,
        private BatchRunner $runner,
        private BookSiteService $site,
        private AiProcessorService $ai,
    ) {
    }

    public static function typeLabels(): array
    {
        return [
            'summarize' => __('Summary'),
            'improve_format' => __('Key points'),
            'blog_article' => __('Chapter article'),
            'x_thread' => __('X thread'),
            'glossary' => __('Glossary'),
            'translate' => __('Full translation'),
            'enhance' => __('Enhanced text'),
            'extract_info' => __('Book information'),
            'audience' => __('Who is this book for?'),
            'reading_guide' => __('Reading guide'),
            'book_article' => __('Book article'),
        ];
    }

    public function show(string $bookIdentify, ChapterFilesService $files): View
    {
        $book = $this->book($bookIdentify);
        $own = $this->site->normalizeLanguage($book->book_language) ?? 'Arabic';
        $providers = array_filter($this->ai->providers(), fn ($p) => $p['available']);

        return view('books.batch', [
            'book' => $book,
            'bookTitle' => \App\Support\AdminBookInfo::display($book)?->title ?? $book->book_identify,
            'chapters' => array_map(fn ($f) => ['file' => $f['file'], 'title' => $f['title'], 'number' => $f['number']], $files->files($book->book_identify)),
            'languages' => $this->site->knownLanguages(),
            'defaultLanguage' => 'Arabic',
            'ownLanguage' => $own,
            'providers' => $providers,
            'defaultProvider' => $this->ai->defaultProvider(),
            'labels' => self::typeLabels(),
            'groups' => [
                'chapter' => array_merge(BatchPlanner::CHAPTER_TYPES, BatchPlanner::FULL_TEXT_TYPES),
                'book' => array_merge(BatchPlanner::OPENING_TYPES, BatchPlanner::SUMMARY_TYPES),
            ],
            'runs' => ProcessingRun::where('book_id', $book->id)->latest()->take(10)->get(),
        ]);
    }

    public function estimate(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        try {
            $plan = $this->planner->plan($book, $this->options($request));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($plan['estimate']);
    }

    public function store(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $options = $this->options($request);
        try {
            $run = $this->planner->create($book, $options, auth()->id());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->runner->start($run);

        return response()->json(['url' => route('book-batch.run', [$book->book_identify, $run->id])]);
    }

    public function run(string $bookIdentify, int $run): View
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);

        return view('books.batch-run', [
            'book' => $book,
            'bookTitle' => \App\Support\AdminBookInfo::display($book)?->title ?? $book->book_identify,
            'run' => $run,
            'labels' => self::typeLabels(),
            'languages' => $this->site->knownLanguages(),
        ]);
    }

    /** حالة التشغيلة (تحدّثها الصفحة كل بضع ثوانٍ) */
    public function status(string $bookIdentify, int $run): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);
        $tasks = $run->tasks()->get(['id', 'type', 'language', 'input_kind', 'original_file', 'status', 'error', 'attempts', 'cost']);

        $grid = [];
        foreach ($tasks as $t) {
            $cell = &$grid[$t->type][$t->language];
            $cell ??= ['total' => 0, 'done' => 0, 'failed' => 0, 'skipped' => 0, 'active' => 0];
            $cell['total']++;
            match ($t->status) {
                'done' => $cell['done']++,
                'failed' => $cell['failed']++,
                'skipped', 'cancelled' => $cell['skipped']++,
                default => $cell['active']++,
            };
            unset($cell);
        }

        return response()->json([
            'status' => $run->status,
            'total' => $run->tasks_total,
            'done' => $run->tasks_done,
            'failed' => $run->tasks_failed,
            'skipped' => $run->tasks_skipped,
            'active' => $tasks->whereIn('status', ['pending', 'queued', 'processing'])->count(),
            'processing' => $tasks->where('status', 'processing')->count(),
            'estimated_cost' => $run->estimated_cost,
            'actual_cost' => round($run->actual_cost, 4),
            'input_tokens' => $run->input_tokens,
            'output_tokens' => $run->output_tokens,
            'grid' => $grid,
            'failures' => $tasks->where('status', 'failed')->take(100)->map(fn ($t) => [
                'id' => $t->id, 'type' => $t->type, 'language' => $t->language, 'file' => $t->original_file, 'error' => $t->error,
            ])->values(),
        ]);
    }

    public function retry(Request $request, string $bookIdentify, int $run): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);
        $count = $this->runner->retry($run, $request->integer('task') ?: null);

        return response()->json(['message' => __(':count tasks queued again.', ['count' => $count])]);
    }

    public function pause(string $bookIdentify, int $run): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);

        return $this->runner->pause($run)
            ? response()->json(['message' => __('The run is paused. Tasks already running will finish; resume it whenever you like.')])
            : response()->json(['message' => __('Only a running run can be paused.')], 422);
    }

    public function resume(string $bookIdentify, int $run): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);

        return $this->runner->resume($run)
            ? response()->json(['message' => __('The run resumed.')])
            : response()->json(['message' => __('Only a paused run can be resumed.')], 422);
    }

    public function cancel(string $bookIdentify, int $run): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $run = ProcessingRun::where('book_id', $book->id)->findOrFail($run);
        $this->runner->cancel($run);

        return response()->json(['message' => __('The run was cancelled. Tasks already running will finish.')]);
    }

    private function options(Request $request): array
    {
        $languages = array_keys($this->site->knownLanguages());
        $providers = array_keys(array_filter($this->ai->providers(), fn ($p) => $p['available']));

        $data = $request->validate([
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['in:' . implode(',', BatchPlanner::allTypes())],
            'primary_language' => ['required', 'in:' . implode(',', $languages)],
            'languages' => ['nullable', 'array', 'max:' . count($languages)],
            'languages.*' => ['in:' . implode(',', $languages)],
            'files' => ['nullable', 'array'],
            'files.*' => ['string', 'max:255'],
            'skip_existing' => ['boolean'],
            'provider' => ['required', 'in:' . implode(',', $providers)],
            'x_thread_mode' => ['nullable', 'in:' . implode(',', XThreadRules::MODES)],
            'x_thread_tweets' => ['nullable', 'integer', 'min:' . XThreadRules::MIN_TWEETS, 'max:' . XThreadRules::MAX_TWEETS],
        ]);

        return [
            'types' => $data['types'],
            'primary_language' => $data['primary_language'],
            'languages' => array_values(array_unique($data['languages'] ?? [])),
            'files' => ! empty($data['files']) ? array_map('basename', $data['files']) : null,
            'skip_existing' => (bool) ($data['skip_existing'] ?? true),
            'provider' => $data['provider'],
            'x_thread' => XThreadRules::normalize(['mode' => $data['x_thread_mode'] ?? null, 'tweets' => $data['x_thread_tweets'] ?? null]),
        ];
    }

    private function book(string $bookIdentify): Book
    {
        return Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
    }
}
