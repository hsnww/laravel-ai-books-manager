<?php

namespace App\Jobs;

use App\Models\SourceBook;
use App\Services\StandardEbooksService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** جلب نص كتاب من Standard Ebooks وإنشاؤه في النظام مقسمًا إلى فصوله */
class DownloadStandardEbookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $sourceBookId, public ?int $userId = null)
    {
    }

    public function handle(StandardEbooksService $service): void
    {
        // انتقال ذري queued ← downloading: إن وصلت مهمتان للكتاب نفسه (طابوران أو عاملان)
        // تعمل الأولى وتخرج الثانية دون شيء
        $claimed = SourceBook::whereKey($this->sourceBookId)
            ->where('status', 'queued')
            ->update(['status' => 'downloading', 'error' => null, 'started_at' => now()]);
        if (! $claimed) {
            return;
        }

        $source = SourceBook::find($this->sourceBookId);

        try {
            $service->download($source, $this->userId);
        } catch (Throwable $e) {
            $source->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
        }
    }

    public function failed(?Throwable $e): void
    {
        SourceBook::whereKey($this->sourceBookId)->where('status', '!=', 'imported')
            ->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 2000)]);
    }
}
