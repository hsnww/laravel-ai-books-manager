<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuthorResource\Pages;
use App\Filament\Resources\AuthorResource\RelationManagers;
use App\Models\Author;
use App\Services\BookSiteService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** المؤلفون والمترجمون: الأسماء والنبذة والجنسية لكل لغة، والتواريخ، وكتبهم */
class AuthorResource extends Resource
{
    protected static ?string $model = Author::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string
    {
        return __('Data Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Authors');
    }

    public static function getModelLabel(): string
    {
        return __('Author');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Authors');
    }

    /** لغات النماذج: العربية والإنجليزية أولًا ثم بقية لغات الموقع */
    public static function formLanguages(): array
    {
        $known = array_keys(app(BookSiteService::class)->knownLanguages());

        return array_values(array_unique(['Arabic', 'English', 'French', 'Spanish', 'Turkish', 'Urdu', 'Indonesian', 'Russian', ...$known]));
    }

    public static function form(Form $form): Form
    {
        $site = app(BookSiteService::class);

        return $form->schema([
            Forms\Components\Section::make(__('Details'))->columns(3)->schema([
                Forms\Components\TextInput::make('names.Arabic')->label(__('Name in Arabic'))->required()->maxLength(200),
                Forms\Components\TextInput::make('names.English')->label(__('Name in English'))->maxLength(200),
                Forms\Components\Select::make('language')->label(__('Writing language'))
                    ->options(collect(self::formLanguages())->mapWithKeys(fn ($l) => [$l => $site->nativeName($l)])->all())
                    ->searchable(),
                Forms\Components\TextInput::make('birth_year')->label(__('Birth year (AD)'))->numeric()->minValue(-3000)->maxValue(2100)
                    ->helperText(__('Negative for BC.')),
                Forms\Components\TextInput::make('death_year')->label(__('Death year (AD)'))->numeric()->minValue(-3000)->maxValue(2100),
                Forms\Components\TextInput::make('wikidata_qid')->label(__('Wikidata ID'))->maxLength(20)->regex('/^Q\d+$/')
                    ->unique(ignoreRecord: true)->placeholder('Q9294')
                    ->suffixAction(fn (?string $state) => $state ? Forms\Components\Actions\Action::make('openWikidata')
                        ->icon('heroicon-o-arrow-top-right-on-square')->url("https://www.wikidata.org/wiki/{$state}", true) : null),
                Forms\Components\TextInput::make('birth_year_hijri')->label(__('Birth year (AH)'))->numeric()->minValue(-700)->maxValue(1600),
                Forms\Components\TextInput::make('death_year_hijri')->label(__('Death year (AH)'))->numeric()->minValue(-700)->maxValue(1600),
                Forms\Components\TextInput::make('slug')->label(__('Link name (slug)'))
                    ->helperText(__('Latin letters and dashes; appears in the author page link. Left empty, it is made from the English name.'))
                    ->maxLength(120)->unique(ignoreRecord: true)->regex('/^[a-z0-9-]+$/'),
            ]),
            // لكل لغة: الاسم والجنسية والنبذة (تُكمَل اللغات الناقصة بزر «إكمال اللغات»)
            Forms\Components\Tabs::make('languages')->columnSpanFull()->tabs(
                collect(self::formLanguages())->map(fn (string $l) => Forms\Components\Tabs\Tab::make($site->nativeName($l))
                    ->schema([
                        Forms\Components\TextInput::make("names.{$l}")->label(__('Name'))->maxLength(200)
                            ->extraInputAttributes(['dir' => $site->direction($l)])
                            ->visible($l !== 'Arabic' && $l !== 'English'),
                        Forms\Components\TextInput::make("nationality.{$l}")->label(__('Nationality'))->maxLength(120)
                            ->extraInputAttributes(['dir' => $site->direction($l)]),
                        Forms\Components\Textarea::make("bio.{$l}")->label(__('Biography'))->rows(6)
                            ->extraInputAttributes(['dir' => $site->direction($l)]),
                    ]))->all()
            ),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name_ar')->label(__('Name in Arabic'))
                    ->getStateUsing(fn (Author $r) => $r->names['Arabic'] ?? null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('names', 'like', "%{$search}%")),
                Tables\Columns\TextColumn::make('name_en')->label(__('Name in English'))
                    ->getStateUsing(fn (Author $r) => $r->names['English'] ?? null),
                Tables\Columns\TextColumn::make('lifespan')->label(__('Years'))
                    ->getStateUsing(fn (Author $r) => $r->lifespan()),
                Tables\Columns\TextColumn::make('books_count')->label(__('Books'))->counts('books')->badge()->sortable(),
                Tables\Columns\TextColumn::make('bio_languages')->label(__('Biography languages'))
                    ->getStateUsing(fn (Author $r) => count(array_filter((array) $r->bio, fn ($b) => trim((string) $b) !== '')))
                    ->badge()->color(fn ($state) => $state ? 'success' : 'gray'),
                Tables\Columns\IconColumn::make('wikidata_qid')->label('Wikidata')->boolean()
                    ->getStateUsing(fn (Author $r) => $r->wikidata_qid !== null),
                Tables\Columns\TextColumn::make('updated_at')->label(__('Updated'))->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('no_bio')->label(__('Without a biography'))->toggle()
                    ->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNull('bio')->orWhere('bio', '[]')->orWhere('bio', '{}'))),
                Tables\Filters\Filter::make('no_books')->label(__('Without books'))->toggle()
                    ->query(fn (Builder $query) => $query->whereDoesntHave('books')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->label(__('Page'))->icon('heroicon-o-eye')->color('gray')
                    ->url(fn (Author $r) => $r->url('Arabic'), true),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('completeLanguages')
                    ->label(__('Complete languages'))
                    ->icon('heroicon-o-language')
                    ->form([self::providerSelect()])
                    ->action(function ($records, array $data) {
                        $records->each(fn (Author $a) => \App\Jobs\AuthorLanguagesJob::dispatch($a->id, $data['provider']));
                        \Filament\Notifications\Notification::make()->success()
                            ->title(__('Language completion requested for :n authors.', ['n' => $records->count()]))->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    /** اختيار مزوّد الذكاء الاصطناعي، والمحلي هو الافتراضي */
    public static function providerSelect(): Forms\Components\Select
    {
        return Forms\Components\Select::make('provider')
            ->label(__('AI model'))
            ->options(fn () => \App\Jobs\TranslateSourceBookInfoJob::providerOptions())
            ->default(fn () => array_key_exists('local', \App\Jobs\TranslateSourceBookInfoJob::providerOptions())
                ? 'local' : app(\App\Services\AiProcessorService::class)->defaultProvider())
            ->required();
    }

    public static function getRelations(): array
    {
        return [RelationManagers\BooksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuthors::route('/'),
            'create' => Pages\CreateAuthor::route('/create'),
            'edit' => Pages\EditAuthor::route('/{record}/edit'),
        ];
    }
}
