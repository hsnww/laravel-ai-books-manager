<?php

namespace App\Filament\Resources\SourceBookResource\Pages;

use App\Filament\Resources\SourceBookResource;
use App\Jobs\HarvestStandardEbooksJob;
use App\Services\StandardEbooksService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSourceBooks extends ListRecords
{
    protected static string $resource = SourceBookResource::class;

    /** حالة آخر عملية جمع تحت عنوان الصفحة */
    public function getSubheading(): ?string
    {
        $s = StandardEbooksService::status();
        if (! $s['updated_at']) {
            return __('Collect book information first, then fetch the text of the books you want.');
        }

        $line = $s['running']
            ? __('Collecting: :done of :target books…', ['done' => $s['collected'], 'target' => $s['target']])
            : __('Last collection: :done of :target books (:time).', ['done' => $s['collected'], 'target' => $s['target'], 'time' => \Illuminate\Support\Carbon::parse($s['updated_at'])->diffForHumans()]);

        if ($s['failed']) {
            $line .= ' ' . __(':count failed.', ['count' => $s['failed']]);
        }
        if ($s['total']) {
            $line .= ' ' . __('Not collected yet: :remaining of :total on the site.', ['remaining' => $s['remaining'], 'total' => $s['total']]);
        }
        if ($s['message']) {
            $line .= ' — ' . $s['message'];
        }

        return $line;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('harvest')
                ->label(__('Collect books'))
                ->icon('heroicon-o-magnifying-glass-plus')
                ->modalHeading(__('Collect book information from Standard Ebooks'))
                ->modalDescription(__('Runs in the background. Books already in the list are skipped, so every run collects new books.'))
                ->form([
                    Forms\Components\TextInput::make('count')
                        ->label(__('Number of books'))
                        ->numeric()->minValue(1)->maxValue(2000)->default(10)->required(),
                    Forms\Components\TextInput::make('delay')
                        ->label(__('Pause between requests (seconds)'))
                        ->helperText(__('So the site does not block us. 10 seconds or more is recommended.'))
                        ->numeric()->minValue(2)->maxValue(600)->default(10)->required(),
                    Forms\Components\Toggle::make('translate')
                        ->label(__('Translate title and description into Arabic'))
                        ->default(true),
                    Forms\Components\Toggle::make('wikidata')
                        ->label(__('Fetch publication year and author death year from Wikidata'))
                        ->helperText(__('Needed to decide whether the book is public domain.'))
                        ->default(true),
                    Forms\Components\Toggle::make('refresh_list')
                        ->label(__('Refresh the list of book links from the site'))
                        ->helperText(__('Only when new books were added to the site. Takes a few minutes.'))
                        ->default(false),
                ])
                ->action(function (array $data) {
                    if (StandardEbooksService::status()['running']) {
                        Notification::make()->title(__('A collection is already running.'))->warning()->send();

                        return;
                    }

                    StandardEbooksService::putStatus([
                        'running' => true, 'target' => (int) $data['count'], 'collected' => 0,
                        'failed' => 0, 'message' => null,
                    ]);

                    HarvestStandardEbooksJob::dispatch(
                        (int) $data['count'],
                        (float) $data['delay'],
                        (bool) $data['translate'],
                        (bool) $data['wikidata'],
                        (bool) $data['refresh_list'],
                    );

                    Notification::make()
                        ->title(__('Collection started in the background.'))
                        ->body(__('The list updates by itself as books arrive.'))
                        ->success()
                        ->send();
                }),
            Actions\Action::make('stop')
                ->label(__('Stop collection'))
                ->color('gray')
                ->icon('heroicon-o-stop')
                ->visible(fn () => StandardEbooksService::status()['running'])
                ->requiresConfirmation()
                ->modalDescription(__('Stops after the current batch (up to 5 books). Also use it if the queue worker stopped and the status stays "collecting".'))
                ->action(fn () => StandardEbooksService::putStatus(['running' => false])),
        ];
    }
}
