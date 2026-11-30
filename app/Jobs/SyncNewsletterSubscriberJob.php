<?php

namespace App\Jobs;

use App\Models\NewsletterSubscriber;
use App\Services\BrevoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** يضيف مشتركًا مؤكَّدًا إلى قائمة لغته في Brevo (يُعاد عند خطأ مؤقت) */
class SyncNewsletterSubscriberJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public function __construct(public int $subscriberId)
    {
    }

    public function backoff(): array
    {
        return [60, 600, 3600];
    }

    public function handle(BrevoService $brevo): void
    {
        $subscriber = NewsletterSubscriber::find($this->subscriberId);
        if (! $subscriber || $subscriber->status !== 'confirmed') {
            return;
        }

        if (! $brevo->configured()) {
            $subscriber->update(['sync_error' => 'BREVO_API_KEY is not set.']);

            return;
        }

        $brevo->subscribe($subscriber->email, $subscriber->language);
        $subscriber->update(['synced_at' => now(), 'sync_error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        NewsletterSubscriber::whereKey($this->subscriberId)->update(['sync_error' => mb_substr((string) $e?->getMessage(), 0, 1000)]);
    }
}
