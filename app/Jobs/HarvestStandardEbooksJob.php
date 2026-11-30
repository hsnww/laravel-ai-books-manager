<?php

namespace App\Jobs;

use App\Services\StandardEbooksService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * جمع معلومات كتب Standard Ebooks على دفعات صغيرة (BATCH كتب في كل مهمة)
 * حتى لا تتجاوز المهمة مهلة الطابور، ثم تعيد جدولة نفسها بعد فترة الاسترخاء للباقي.
 */
class HarvestStandardEbooksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BATCH = 5;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public int $remaining,
        public float $pause = 10,
        public bool $translate = true,
        public bool $wikidata = true,
        public bool $refreshList = false,
    ) {
    }

    public function handle(StandardEbooksService $service): void
    {
        // أُوقف الجمع من لوحة التحكم: لا دفعات أخرى
        if (! StandardEbooksService::status()['running']) {
            return;
        }

        $batch = min(self::BATCH, $this->remaining);

        try {
            $result = $service->harvest($batch, $this->pause, $this->translate, $this->wikidata, $this->refreshList, $this->timeout - 100);
        } catch (Throwable $e) {
            Log::error('Standard Ebooks harvest failed: ' . $e->getMessage());
            StandardEbooksService::putStatus(['running' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);

            return;
        }

        $status = StandardEbooksService::status();
        $left = $this->remaining - $result['collected'] - count($result['failed']);
        $more = $status['running'] && $left > 0 && $result['remaining'] > 0 && $result['collected'] > 0;

        StandardEbooksService::putStatus([
            'running' => $more,
            'collected' => $status['collected'] + $result['collected'],
            'failed' => $status['failed'] + count($result['failed']),
            'total' => $result['total'],
            'remaining' => $result['remaining'],
            'message' => $result['failed'] ? __('Could not fetch: :urls', ['urls' => implode(', ', $result['failed'])]) : null,
        ]);

        if ($more) {
            self::dispatch($left, $this->pause, $this->translate, $this->wikidata)
                ->delay(now()->addSeconds((int) ceil($this->pause)));
        }
    }

    public function failed(?Throwable $e): void
    {
        StandardEbooksService::putStatus(['running' => false, 'message' => mb_substr((string) $e?->getMessage(), 0, 500)]);
    }
}
