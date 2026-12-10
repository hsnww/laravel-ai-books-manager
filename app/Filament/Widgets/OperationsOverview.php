<?php

namespace App\Filament\Widgets;

use App\Models\ProcessingRun;
use App\Services\LocalAiRelay;
use App\Support\ProcessingHealth;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * حالة التشغيل: جهاز المعالجة المحلي، والطوابير (منتظرة وجارية، وطابور لا يسحب منه عامل)،
 * والمهام الفاشلة، والتشغيلات النشطة والمتعثرة. يتحدث كل 30 ثانية.
 */
class OperationsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static ?string $pollingInterval = '30s';

    /** طابور فيه مهام ولم يسحب منها عامل منذ هذه المدة: العامل متوقف */
    private const IDLE_MINUTES = 10;

    /** الطوابير بأسمائها في docker-compose.prod.yml */
    private const QUEUES = ['default' => 'General queue', 'ai' => 'AI queue', 'ai-local' => 'Local AI queue'];

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('manage-books');
    }

    protected function getHeading(): ?string
    {
        return __('System status');
    }

    protected function getStats(): array
    {
        return array_values(array_filter([
            $this->localMachine(),
            ...$this->queues(),
            $this->failedJobs(),
            $this->runs(),
        ]));
    }

    private function localMachine(): ?Stat
    {
        $mode = LocalAiRelay::mode();
        if ($mode === null) {
            return null;
        }
        if ($mode === 'direct') {
            return Stat::make(__('Processing machine'), __('Direct connection'))->icon('heroicon-o-computer-desktop')->color('info');
        }

        $relay = app(LocalAiRelay::class);
        $online = $relay->isOnline();
        $pending = $relay->pendingCount();
        $seen = $relay->lastSeen();

        $description = collect([
            $seen ? __('Last seen :time', ['time' => $seen->diffForHumans()]) : __('Never connected'),
            $pending ? __(':count requests waiting', ['count' => $pending]) : null,
        ])->filter()->implode(' · ');

        return Stat::make(__('Processing machine'), $online ? __('Online') : __('Offline'))
            ->description($description)
            ->descriptionIcon($online ? 'heroicon-m-signal' : 'heroicon-m-signal-slash')
            ->icon('heroicon-o-computer-desktop')
            ->color($online ? 'success' : ($pending ? 'danger' : 'warning'));
    }

    /** @return Stat[] */
    private function queues(): array
    {
        $rows = DB::table(config('queue.connections.database.table', 'jobs'))
            ->selectRaw('queue, COUNT(*) n, SUM(reserved_at IS NOT NULL) running, MIN(CASE WHEN reserved_at IS NULL THEN available_at END) oldest')
            ->groupBy('queue')->get()->keyBy('queue');
        $idleSince = now()->subMinutes(self::IDLE_MINUTES)->timestamp;

        return collect(self::QUEUES)->map(function (string $label, string $queue) use ($rows, $idleSince) {
            $row = $rows->get($queue);
            $running = (int) ($row->running ?? 0);
            $waiting = (int) ($row->n ?? 0) - $running;
            // ينتظر ولا شيء يُعالج منذ مدة: لا عامل يسحب من هذا الطابور
            $stuck = $waiting > 0 && $running === 0 && $row->oldest && $row->oldest < $idleSince;

            return Stat::make(__($label), $waiting)
                ->description($stuck
                    ? __('No worker since :time', ['time' => \Illuminate\Support\Carbon::createFromTimestamp($row->oldest)->diffForHumans()])
                    : __('Waiting · :count running now', ['count' => $running]))
                ->descriptionIcon($stuck ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-queue-list')
                ->icon('heroicon-o-queue-list')
                ->color($stuck ? 'danger' : ($running ? 'success' : 'gray'));
        })->values()->all();
    }

    private function failedJobs(): Stat
    {
        $table = DB::table(config('queue.failed.table', 'failed_jobs'));
        $recent = (clone $table)->where('failed_at', '>', now()->subDay())->count();
        $last = (clone $table)->max('failed_at');

        return Stat::make(__('Failed jobs'), $table->count())
            ->description($last
                ? __(':count in the last 24 hours · last :time', ['count' => $recent, 'time' => \Illuminate\Support\Carbon::parse($last)->diffForHumans()])
                : __('None'))
            ->descriptionIcon('heroicon-m-x-circle')
            ->icon('heroicon-o-exclamation-circle')
            ->color($recent ? 'danger' : 'gray');
    }

    private function runs(): Stat
    {
        $active = ProcessingRun::whereIn('status', ['queued', 'running', 'paused'])->get();
        $stalled = ProcessingHealth::stalled($active)->count();
        $paused = $active->where('status', 'paused')->count();

        return Stat::make(__('Active processing runs'), $active->count())
            ->description($stalled
                ? __(':count with no progress for :minutes+ minutes', ['count' => $stalled, 'minutes' => ProcessingHealth::STALL_MINUTES])
                : ($paused ? __(':count paused', ['count' => $paused]) : __('Open the processing queue')))
            ->descriptionIcon($stalled ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-arrow-top-right-on-square')
            ->icon('heroicon-o-cpu-chip')
            ->color($stalled ? 'danger' : ($active->count() ? 'success' : 'gray'))
            ->url(route('processing-queue'));
    }
}
