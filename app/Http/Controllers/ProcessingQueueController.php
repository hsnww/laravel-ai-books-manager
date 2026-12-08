<?php

namespace App\Http\Controllers;

use App\Models\ProcessingRun;
use App\Models\ProcessingTask;
use App\Services\AiProcessorService;
use App\Services\Batch\BatchRunner;
use App\Services\BookSiteService;
use App\Services\LocalAiRelay;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * طابور المعالجة لكل الكتب: التشغيلات النشطة، وما ينتظر في كل منها (الكتاب، والنوع، واللغات)،
 * وما يُعالج الآن، وتقدير الزمن المتبقي لكل طابور. الصفحة تحدّث نفسها.
 */
class ProcessingQueueController extends Controller
{
    /** مهام لم تنتهِ: pending (تنتظر مخرجًا تُترجم منه)، queued (في الطابور)، processing (الآن) */
    private const OPEN = ['pending', 'queued', 'processing'];

    public function __invoke(Request $request, AiProcessorService $ai, BookSiteService $site)
    {
        $data = $this->data($ai, $site);

        return $request->boolean('partial')
            ? view('processing-queue.board', $data)
            : view('processing-queue.index', $data);
    }

    /** عدد التشغيلات النشطة (لشارة الروابط) */
    public static function activeCount(): int
    {
        return ProcessingRun::whereIn('status', ['queued', 'running'])->count();
    }

    private function data(AiProcessorService $ai, BookSiteService $site): array
    {
        // الموقوفة مؤقتًا تُعرض مع الجارية (تُستأنف من صفحتها)، ولا تدخل في تقدير زمن الطابور
        $active = ProcessingRun::with('book.bookInfos')->whereIn('status', ['queued', 'running', 'paused'])->orderBy('id')->get();
        $recent = ProcessingRun::with('book.bookInfos')->whereNotIn('status', ['queued', 'running', 'paused'])
            ->where('updated_at', '>', now()->subDay())->latest('updated_at')->take(8)->get();

        $counts = ProcessingTask::whereIn('run_id', $active->pluck('id'))
            ->selectRaw('run_id, type, language, status, COUNT(*) n')
            ->groupBy('run_id', 'type', 'language', 'status')->get()->groupBy('run_id');
        $now = ProcessingTask::whereIn('run_id', $active->pluck('id'))->where('status', 'processing')
            ->get(['run_id', 'type', 'language', 'original_file', 'started_at'])->groupBy('run_id');

        $providers = $ai->providers();
        $labels = BookBatchController::typeLabels();
        $runs = $active->map(fn (ProcessingRun $run) => $this->runRow($run, $counts->get($run->id, collect()), $now->get($run->id, collect()), $labels, $providers, $site));

        return [
            'runs' => $runs,
            'queues' => $this->queues($runs, $providers),
            'recent' => $recent->map(fn (ProcessingRun $run) => (object) [
                'run' => $run,
                'title' => $this->title($run),
                'provider' => $providers[$run->provider]['label'] ?? $run->provider,
            ]),
            'checkedAt' => now(),
        ];
    }

    private function runRow(ProcessingRun $run, Collection $counts, Collection $now, array $labels, array $providers, BookSiteService $site): object
    {
        $types = [];
        foreach ($counts as $c) {
            $row = &$types[$c->type];
            $row ??= ['label' => $labels[$c->type] ?? $c->type, 'waiting' => 0, 'blocked' => 0, 'processing' => 0, 'done' => 0, 'failed' => 0, 'languages' => []];
            match ($c->status) {
                'queued' => $row['waiting'] += $c->n,
                'pending' => $row['blocked'] += $c->n,
                'processing' => $row['processing'] += $c->n,
                'done' => $row['done'] += $c->n,
                'failed' => $row['failed'] += $c->n,
                default => null, // متخطاة أو ملغاة: لا تُعد
            };
            if (in_array($c->status, self::OPEN, true)) {
                $row['languages'][$site->nativeName($c->language)] = ($row['languages'][$site->nativeName($c->language)] ?? 0) + $c->n;
            }
            unset($row);
        }
        // الأنواع التي بقي فيها عمل أولًا
        uasort($types, fn ($a, $b) => ($b['waiting'] + $b['blocked'] + $b['processing'] > 0) <=> ($a['waiting'] + $a['blocked'] + $a['processing'] > 0));

        $sum = fn (string $key) => array_sum(array_column($types, $key));

        return (object) [
            'run' => $run,
            'title' => $this->title($run),
            'provider' => $providers[$run->provider]['label'] ?? $run->provider,
            'queue' => BatchRunner::queueFor($run->provider),
            'types' => $types,
            'waiting' => $sum('waiting'),
            'blocked' => $sum('blocked'),
            'processing' => $sum('processing'),
            'done' => $sum('done'),
            'failed' => $sum('failed'),
            'total' => $sum('waiting') + $sum('blocked') + $sum('processing') + $sum('done') + $sum('failed'),
            'now' => $now->map(fn ($t) => (object) [
                'type' => $labels[$t->type] ?? $t->type,
                'language' => $site->nativeName($t->language),
                'file' => $t->original_file,
                'since' => $t->started_at,
            ]),
        ];
    }

    /**
     * ملخص كل طابور (لكل طابور عامل واحد يعالج مهمة في كل مرة): المتبقي، ومتوسط زمن المهمة
     * في الساعات الست الأخيرة، والزمن التقديري لإنهاء ما فيه.
     */
    private function queues(Collection $runs, array $providers): array
    {
        $queues = [];
        foreach ($runs->reject(fn ($r) => $r->run->isPaused())->groupBy('queue') as $queue => $group) {
            $remaining = $group->sum(fn ($r) => $r->waiting + $r->blocked + $r->processing);
            $providerKeys = $group->pluck('run.provider')->unique();

            $avg = ProcessingTask::query()
                ->join('processing_runs', 'processing_runs.id', '=', 'processing_tasks.run_id')
                ->whereIn('processing_runs.provider', $providerKeys)
                ->where('processing_tasks.status', 'done')
                ->whereNotNull('processing_tasks.started_at')
                ->where('processing_tasks.finished_at', '>', now()->subHours(6))
                ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, processing_tasks.started_at, processing_tasks.finished_at)) s')
                ->value('s');

            $queues[$queue] = (object) [
                'name' => $providerKeys->map(fn ($p) => $providers[$p]['label'] ?? $p)->implode(' / '),
                'local' => $queue === BatchRunner::queueFor('local'),
                'runs' => $group->count(),
                'remaining' => $remaining,
                'processing' => $group->sum('processing'),
                'avg' => $avg ? (int) round($avg) : null,
                'eta' => $avg ? (int) round($avg * $remaining) : null,
                // جهاز المعالجة عبر المرحّل: متصل أم لا
                'online' => $queue === BatchRunner::queueFor('local') && LocalAiRelay::mode() === 'relay'
                    ? app(LocalAiRelay::class)->isOnline() : null,
            ];
        }

        return $queues;
    }

    private function title(ProcessingRun $run): string
    {
        return $run->book
            ? (\App\Support\AdminBookInfo::display($run->book)?->title ?? $run->book->book_identify)
            : '#' . $run->book_id;
    }
}
