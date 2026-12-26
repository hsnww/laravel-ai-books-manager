<?php

namespace App\Filament\Resources\AuthorResource\Pages;

use App\Filament\Resources\AuthorResource;
use App\Models\Author;
use App\Services\Authors\AuthorService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAuthor extends EditRecord
{
    protected static string $resource = AuthorResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = self::clean($data);
        if (($data['slug'] ?? '') === '') {
            $data['slug'] = $this->record->slug ?: Author::uniqueSlug($data['names'] ?? []);
        }

        return $data;
    }

    /** يحذف الحقول اللغوية الفارغة (لا تُعد اللغة مكتملة بنص فارغ) */
    public static function clean(array $data): array
    {
        foreach (['names', 'bio', 'nationality'] as $field) {
            $data[$field] = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) ($data[$field] ?? [])), fn ($v) => $v !== null && $v !== '');
        }
        $data['wikidata_qid'] = ($data['wikidata_qid'] ?? '') ?: null;

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view')->label(__('Page'))->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => $this->record->url('Arabic'), true),

            Actions\Action::make('wikidata')->label(__('Update from Wikidata'))->icon('heroicon-o-arrow-path')->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Fills the empty fields (years, nationality, writing language, names) from Wikidata. Fields you already filled are kept.'))
                ->action(function () {
                    $ok = app(AuthorService::class)->refreshFromWikidata($this->record);
                    $ok
                        ? Notification::make()->success()->title(__('Updated from Wikidata.'))->send()
                        : Notification::make()->warning()->title(__('Not found on Wikidata. Check the Wikidata ID or the English name.'))->send();
                    $this->refreshFormData(['names', 'nationality', 'birth_year', 'death_year', 'birth_year_hijri', 'death_year_hijri', 'language', 'wikidata_qid']);
                }),

            Actions\Action::make('languages')->label(__('Complete languages'))->icon('heroicon-o-language')
                ->modalDescription(__('Writes the biography if it is missing, then translates the name, nationality and biography into every language of the author\'s books that lacks them.'))
                ->form([
                    AuthorResource::providerSelect(),
                    Forms\Components\Toggle::make('rewrite')->label(__('Rewrite the biography from scratch'))->default(false),
                ])
                ->action(function (array $data) {
                    \App\Jobs\AuthorLanguagesJob::dispatch($this->record->id, $data['provider'], (bool) $data['rewrite']);
                    Notification::make()->success()->title(__('Requested. The languages are filled within a few minutes; reload the page to see them.'))->send();
                }),

            Actions\Action::make('merge')->label(__('Merge into another author'))->icon('heroicon-o-arrows-pointing-in')->color('warning')
                ->modalDescription(__('For a duplicate: its books move to the chosen author, its empty fields fill the chosen author\'s, and this record is deleted.'))
                ->form([
                    Forms\Components\Select::make('target')->label(__('Keep this author'))->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Author::where('id', '!=', $this->record->id)
                            ->where('names', 'like', "%{$search}%")->limit(20)->get()
                            ->mapWithKeys(fn (Author $a) => [$a->id => $a->name('Arabic') . ' — ' . $a->name('English') . ($a->lifespan() ? ' (' . $a->lifespan() . ')' : '')])->all()),
                ])
                ->requiresConfirmation()
                ->action(function (array $data) {
                    $target = Author::findOrFail($data['target']);
                    app(AuthorService::class)->merge($this->record, $target);
                    Notification::make()->success()->title(__('Merged into :name.', ['name' => $target->name('Arabic')]))->send();
                    $this->redirect(AuthorResource::getUrl('edit', ['record' => $target]));
                }),

            Actions\DeleteAction::make(),
        ];
    }
}
