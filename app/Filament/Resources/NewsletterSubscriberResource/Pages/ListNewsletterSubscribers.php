<?php

namespace App\Filament\Resources\NewsletterSubscriberResource\Pages;

use App\Filament\Resources\NewsletterSubscriberResource;
use App\Http\Controllers\NewsletterController;
use App\Models\NewsletterSubscriber;
use App\Services\BrevoService;
use Filament\Resources\Pages\ListRecords;

class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;

    /** المؤكَّدون لكل لغة، وحالة الربط مع Brevo */
    public function getSubheading(): ?string
    {
        $languages = NewsletterController::languages();
        $counts = NewsletterSubscriber::where('status', 'confirmed')
            ->selectRaw('language, COUNT(*) AS n')->groupBy('language')->pluck('n', 'language');

        $parts = $counts->map(fn ($n, $l) => ($languages[$l] ?? $l) . ': ' . $n)->values()->implode(' · ');
        $line = __('Confirmed: :total', ['total' => $counts->sum()]) . ($parts ? " ({$parts})" : '');

        if (! app(BrevoService::class)->configured()) {
            $line .= ' — ' . __('Brevo is not connected: add BREVO_API_KEY to the server .env.');
        }

        return $line;
    }
}
