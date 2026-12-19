<?php

namespace App\Jobs;

use App\Models\SourceBook;
use App\Services\LoveReadService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * جلب كتاب من loveread.ec صفحةً صفحة. الكتاب الطويل (مئات الصفحات بمهلة بين الطلبات)
 * يتجاوز مهلة عامل الطابور، فتعمل كل مهمة BUDGET ثانية ثم تجدول مهمة تكمل من الصفحة التالية
 * (الصفحات المجلوبة محفوظة على القرص). بعد آخر صفحة يُنشأ الكتاب مقسمًا إلى فصوله.
 */
class DownloadLoveReadBookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BUDGET = 600;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $sourceBookId, public ?int $userId = null, public bool $continuation = false)
    {
    }

    public function handle(LoveReadService $service): void
    {
        // انتقال ذري queued ← downloading (المهمة الأولى)، أو متابعة كتاب ما زال قيد الجلب
        $claimed = $this->continuation
            ? SourceBook::whereKey($this->sourceBookId)->where('status', 'downloading')->exists()
            : SourceBook::whereKey($this->sourceBookId)->where('status', 'queued')
                ->update(['status' => 'downloading', 'error' => null, 'started_at' => now()]);
        if (! $claimed) {
            return;
        }

        $source = SourceBook::find($this->sourceBookId);

        try {
            $finished = $service->step($source, $this->userId, microtime(true) + self::BUDGET, (float) config('services.loveread.delay', 1.0));
        } catch (Throwable $e) {
            $source->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);

            return;
        }

        if (! $finished) {
            self::dispatch($this->sourceBookId, $this->userId, true)->delay(now()->addSeconds(2));
        }
    }

    public function failed(?Throwable $e): void
    {
        SourceBook::whereKey($this->sourceBookId)->where('status', '!=', 'imported')
            ->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 2000)]);
    }
}
