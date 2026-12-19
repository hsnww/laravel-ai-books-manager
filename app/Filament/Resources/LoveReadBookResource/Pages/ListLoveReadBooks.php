<?php

namespace App\Filament\Resources\LoveReadBookResource\Pages;

use App\Filament\Resources\LoveReadBookResource;
use App\Services\LoveReadService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListLoveReadBooks extends ListRecords
{
    protected static string $resource = LoveReadBookResource::class;

    public function getSubheading(): ?string
    {
        return __('Add a book by its number: for https://loveread.ec/book-comments.php?book=140737 enter 140737.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('fetch_by_id')
                ->label(__('Fetch by number'))
                ->icon('heroicon-o-arrow-down-tray')
                ->modalHeading(__('Fetch books from LoveRead'))
                ->modalDescription(__('The book info (title, author, publisher, year, genres, description) and its full text are fetched in the background, page by page. The text gets ##### before every chapter heading, the book is created and split into chapters, and its info is translated into Arabic.'))
                ->form([
                    Forms\Components\Textarea::make('ids')
                        ->label(__('Book numbers or links'))
                        ->helperText(__('One per line, or separated by commas.'))
                        ->placeholder("140737\nhttps://loveread.ec/book-comments.php?book=1522")
                        ->rows(4)
                        ->required()
                        ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if (! LoveReadService::parseIds((string) $value)) {
                                $fail(__('No book number was found.'));
                            }
                        }),
                    Forms\Components\TextInput::make('delay')
                        ->label(__('Pause between books (seconds)'))
                        ->numeric()->minValue(0)->maxValue(600)->default(15)->required(),
                    LoveReadBookResource::providerField(),
                    Forms\Components\Checkbox::make('rights_declaration')
                        ->label(__('I confirm that I have the right to use these books, and I am responsible for this upload.'))
                        ->helperText(__('A book is marked public domain only when Wikidata shows its author writes in Russian and died more than 70 years ago; every other book stays protected until you review it.'))
                        ->accepted(),
                ])
                ->action(function (array $data, LoveReadService $service) {
                    $records = collect(LoveReadService::parseIds($data['ids']))->map(fn ($id) => $service->register($id));
                    LoveReadBookResource::queueDownloads($records, $data);
                }),
        ];
    }
}
