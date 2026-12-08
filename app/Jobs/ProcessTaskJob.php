<?php

namespace App\Jobs;

use App\Models\ProcessingTask;
use App\Services\Batch\BatchRunner;
use App\Services\LocalAiRelay;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * مهمة معالجة دفعية واحدة (نوع × لغة × مدخل) على طابور "ai" (أو "ai-local" للنموذج المحلي).
 * الأخطاء المؤقتة (حد الطلبات، ازدحام الخادم، انقطاع) تُعاد بتأخير متزايد؛ غيرها يُسجل فشلًا
 * ولا يوقف بقية التشغيلة.
 */
class ProcessTaskJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** محاولات المهمة نفسها (إعادة الإرسال بعد خطأ مؤقت تُحتسب محاولة) */
    public int $tries = 6;

    public int $timeout = 1800; // أقل من retry_after (1900): الفصل الطويل بالنموذج المحلي عدة طلبات

    /** تأخير إعادة المحاولة بالثواني بعد خطأ مؤقت */
    private const BACKOFF = [30, 60, 120, 300, 600];

    /** إعادة فحص اتصال جهاز المعالجة بالثواني */
    private const OFFLINE_RECHECK = 120;

    public function __construct(public int $taskId)
    {
    }

    public function handle(BatchRunner $runner): void
    {
        $task = ProcessingTask::with('run.book')->find($this->taskId);
        if (! $task || ! in_array($task->status, ['queued', 'processing'], true)) {
            return;
        }
        if ($task->run->status === 'cancelled') {
            $task->update(['status' => 'cancelled', 'finished_at' => now()]);
            $runner->advance($task->run);

            return;
        }
        // التشغيلة موقوفة مؤقتًا: تعود المهمة إلى الانتظار، ويرسلها الاستئناف من جديد
        if ($task->run->status === 'paused') {
            // (processing هنا: رسالة أعيد تسليمها بعد انقطاع العامل، لا مهمة يعالجها عامل آخر)
            ProcessingTask::whereKey($task->id)->whereIn('status', ['queued', 'processing'])->update(['status' => 'pending']);

            return;
        }

        // جهاز المعالجة مطفأ (عبر المرحّل): تنتظر المهمة دون أن تُحتسب محاولة، فتكمل حين يعود
        if ($task->run->provider === 'local' && LocalAiRelay::mode() === 'relay' && ! app(LocalAiRelay::class)->isOnline()) {
            self::dispatch($this->taskId)->onQueue(BatchRunner::queueFor('local'))->delay(now()->addSeconds(self::OFFLINE_RECHECK));

            return;
        }

        $task->update(['status' => 'processing', 'attempts' => $task->attempts + 1, 'started_at' => $task->started_at ?? now()]);
        $result = $runner->execute($task);

        // الحد بمحاولات المهمة المحفوظة لا بمحاولات هذه الرسالة في الطابور: انتظار الجهاز المطفأ يرسل
        // رسالة جديدة يبدأ عدّادها من الصفر، فكانت مهمة يعتذر عنها النموذج تُعاد بلا نهاية (23 مرة)
        if (! $result['success'] && $result['retryable'] && $task->attempts < $this->tries) {
            // التوكنات المستهلكة في المحاولة الفاشلة تُحتسب أيضًا
            $task->update([
                'status' => 'queued',
                'error' => mb_substr((string) $result['error'], 0, 1000),
                'input_tokens' => $task->input_tokens + $result['input_tokens'],
                'output_tokens' => $task->output_tokens + $result['output_tokens'],
            ]);
            $this->release(self::BACKOFF[min(max($task->attempts - 1, 0), count(self::BACKOFF) - 1)]);

            return;
        }

        $runner->complete($task, $result);
    }

    /** انهيار غير متوقع أو انتهاء المهلة: تُسجل فاشلة وتستمر التشغيلة */
    public function failed(\Throwable $e): void
    {
        Log::error('Batch task failed', ['task' => $this->taskId, 'error' => $e->getMessage()]);
        if ($task = ProcessingTask::with('run')->find($this->taskId)) {
            app(BatchRunner::class)->complete($task, [
                'success' => false, 'error' => $e->getMessage(), 'input_tokens' => 0, 'output_tokens' => 0, 'retryable' => false,
            ]);
        }
    }
}
