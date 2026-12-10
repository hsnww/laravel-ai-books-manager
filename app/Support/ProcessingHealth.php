<?php

namespace App\Support;

use App\Models\ProcessingRun;
use App\Models\ProcessingTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** آخر نشاط للتشغيلات النشطة، ومعرفة المتعثر منها (لا مهمة بدأت ولا انتهت منذ مدة) */
class ProcessingHealth
{
    public const STALL_MINUTES = 30;

    /** آخر نشاط لكل تشغيلة: أحدث بدء أو انتهاء لمهامها، أو تحديث التشغيلة نفسها (استعلام واحد) */
    public static function lastActivity(Collection $runs): Collection
    {
        if ($runs->isEmpty()) {
            return collect();
        }

        $tasks = ProcessingTask::whereIn('run_id', $runs->pluck('id'))
            ->selectRaw('run_id, MAX(started_at) s, MAX(finished_at) f')->groupBy('run_id')->get()->keyBy('run_id');

        return $runs->mapWithKeys(function (ProcessingRun $run) use ($tasks) {
            $t = $tasks->get($run->id);
            $times = array_filter([$run->updated_at, $t?->s ? Carbon::parse($t->s) : null, $t?->f ? Carbon::parse($t->f) : null]);

            return [$run->id => collect($times)->max()];
        });
    }

    /** الجارية أو المنتظرة في الطابور (لا الموقوفة مؤقتًا) بلا نشاط منذ STALL_MINUTES */
    public static function stalled(Collection $runs): Collection
    {
        $runs = $runs->whereIn('status', ['queued', 'running']);
        $last = self::lastActivity($runs);
        $limit = now()->subMinutes(self::STALL_MINUTES);

        return $runs->filter(fn (ProcessingRun $run) => ($last[$run->id] ?? null)?->lt($limit));
    }

    public static function isStalled(ProcessingRun $run, ?Carbon $lastActivity): bool
    {
        return in_array($run->status, ['queued', 'running'], true)
            && $lastActivity && $lastActivity->lt(now()->subMinutes(self::STALL_MINUTES));
    }
}
