<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SeoMetaResource\Pages;
use App\Models\Book;
use App\Models\SeoMeta;
use App\Services\BookSiteService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * تعديل بيانات محركات البحث لصفحة محددة من موقع الكتاب.
 * كل حقل فارغ = تُستعمل القيمة المولّدة تلقائيًا من المحتوى.
 */
class SeoMetaResource extends Resource
{
    protected static ?string $model = SeoMeta::class;

    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass';

    /** صفحات تخص عنصرًا (فصل أو مقال)؛ البقية فهارس بلا مفتاح */
    private const ITEM_PAGES = ['chapter', 'summary', 'key_point', 'article'];

    public static function getNavigationGroup(): string
    {
        return __('Content Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Search engine optimization');
    }

    public static function getModelLabel(): string
    {
        return __('SEO entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Search engine optimization');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make(__('Page'))
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('book_id')
                        ->label(__('Book'))
                        ->options(fn () => Book::with('bookInfos')->get()->mapWithKeys(
                            fn (Book $b) => [$b->id => $b->bookInfos->first()?->title ?: $b->book_identify]
                        ))
                        ->searchable()
                        ->required()
                        ->live(),
                    Forms\Components\Select::make('language')
                        ->label(__('Content language'))
                        ->options(function (Get $get) {
                            $book = Book::find($get('book_id'));
                            $site = app(BookSiteService::class);

                            return $book ? $site->languages($book)->mapWithKeys(fn ($l) => [$l => $site->nativeName($l)])->all() : [];
                        })
                        ->required()
                        ->live(),
                    Forms\Components\Select::make('page')
                        ->label(__('Page type'))
                        ->options(SeoMeta::pageLabels())
                        ->required()
                        ->live()
                        // صفحة واحدة لكل (كتاب، لغة، نوع، عنصر)
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('book_id', $get('book_id'))
                            ->where('language', $get('language'))
                            ->where('page_key', in_array($get('page'), self::ITEM_PAGES, true) ? (string) $get('page_key') : ''))
                        ->validationMessages(['unique' => __('This page already has SEO data. Edit the existing entry.')]),
                    Forms\Components\Select::make('page_key')
                        ->label(fn (Get $get) => $get('page') === 'article' ? __('Article') : __('Chapter'))
                        ->options(fn (Get $get) => self::itemOptions($get('book_id'), $get('language'), $get('page')))
                        ->searchable()
                        ->visible(fn (Get $get) => in_array($get('page'), self::ITEM_PAGES, true))
                        ->required(fn (Get $get) => in_array($get('page'), self::ITEM_PAGES, true))
                        ->live(),
                    Forms\Components\Placeholder::make('page_url')
                        ->label(__('Page address'))
                        ->columnSpanFull()
                        ->content(function (Get $get) {
                            $url = self::pageUrl($get('book_id'), $get('language'), $get('page'), $get('page_key'));

                            return $url
                                ? new \Illuminate\Support\HtmlString('<a href="' . e($url) . '" target="_blank" class="text-primary-600 underline" dir="ltr">' . e(urldecode($url)) . '</a>')
                                : '—';
                        }),
                ]),

            Forms\Components\Section::make(__('Search engine data'))
                ->description(__('Leave a field empty to use the value generated automatically from the content.'))
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label(__('Page title'))
                        ->maxLength(255)
                        ->live(debounce: 400)
                        ->hint(fn (?string $state) => mb_strlen((string) $state) . ' / 60')
                        ->helperText(__('Shown as the result headline. Best under 60 characters, with the main keyword first.')),
                    Forms\Components\Textarea::make('description')
                        ->label(__('Description'))
                        ->rows(3)
                        ->maxLength(500)
                        ->live(debounce: 400)
                        ->hint(fn (?string $state) => mb_strlen((string) $state) . ' / 160')
                        ->helperText(__('Shown under the headline. Best between 120 and 160 characters.')),
                    Forms\Components\TextInput::make('keywords')
                        ->label(__('Keywords'))
                        ->maxLength(500)
                        ->helperText(__('Separated by commas.')),
                    Forms\Components\Toggle::make('noindex')
                        ->label(__('Hide from search engines'))
                        ->helperText(__('The page stays available to visitors but is removed from the sitemap and marked noindex.')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('book_id')
                    ->label(__('Book'))
                    ->formatStateUsing(fn (SeoMeta $record) => $record->book?->bookInfos()->value('title') ?: $record->book?->book_identify),
                Tables\Columns\TextColumn::make('language')->label(__('Content language'))->badge(),
                Tables\Columns\TextColumn::make('page')
                    ->label(__('Page type'))
                    ->formatStateUsing(fn (string $state) => SeoMeta::pageLabels()[$state] ?? $state),
                Tables\Columns\TextColumn::make('page_key')->label('#'),
                Tables\Columns\TextColumn::make('title')->label(__('Page title'))->limit(50)->placeholder(__('Automatic')),
                Tables\Columns\IconColumn::make('noindex')->label(__('Hidden'))->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->label(__('Last Modified'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('page')->label(__('Page type'))->options(SeoMeta::pageLabels()),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label(__('Open page'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (SeoMeta $r) => self::pageUrl($r->book_id, $r->language, $r->page, $r->page_key))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSeoMetas::route('/'),
            'create' => Pages\CreateSeoMeta::route('/create'),
            'edit' => Pages\EditSeoMeta::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> الفصول أو المقالات المتاحة لنوع الصفحة */
    private static function itemOptions(mixed $bookId, ?string $language, ?string $page): array
    {
        $book = $bookId ? Book::find($bookId) : null;

        if (! $book || ! $language || ! in_array($page, self::ITEM_PAGES, true)) {
            return [];
        }

        $site = app(BookSiteService::class);

        if ($page === 'article') {
            return $site->articles($book, $language)->mapWithKeys(fn ($a) => [(string) $a->id => $a->title])->all();
        }

        $flag = ['chapter' => 'has_text', 'summary' => 'has_summary', 'key_point' => 'has_key_points'][$page];

        return $site->outline($book, $language)
            ->where($flag, true)
            ->mapWithKeys(fn ($c) => [(string) $c->number => "{$c->number}. {$c->title}"])
            ->all();
    }

    public static function pageUrl(mixed $bookId, ?string $language, ?string $page, ?string $key): ?string
    {
        $book = $bookId ? Book::with('bookInfos')->find($bookId) : null;

        if (! $book || ! $language || ! $page) {
            return null;
        }

        $site = app(BookSiteService::class);
        $site->ensureSlug($book);

        if (! in_array($page, self::ITEM_PAGES, true)) {
            return $site->url($book, $language, $page);
        }

        if ($key === null || $key === '') {
            return null;
        }

        $item = $page === 'article'
            ? $site->articles($book, $language)->firstWhere('id', (int) $key)
            : $site->outline($book, $language)->firstWhere('number', (int) $key);

        return $item ? $site->url($book, $language, $page, $item) : null;
    }
}
