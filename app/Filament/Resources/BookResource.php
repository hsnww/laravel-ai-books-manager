<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BookResource\Pages;
use App\Filament\Resources\BookResource\RelationManagers;
use App\Models\Book;
use App\Helpers\LanguageHelper;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class BookResource extends Resource
{
    protected static ?string $model = Book::class;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationGroup = null;
    protected static ?string $navigationLabel = null;
    protected static ?string $modelLabel = null;
    protected static ?string $pluralModelLabel = null;

    public static function getNavigationGroup(): string
    {
        return __('Data Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Books');
    }

    public static function getModelLabel(): string
    {
        return __('Book');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Books');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('book_identify')
                    ->label('معرف الكتاب')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),

                // رابط موقع الكتاب: يُولَّد من العنوان عند أول زيارة، وتغييره يكسر الروابط المنشورة سابقًا
                Forms\Components\TextInput::make('slug')
                    ->label(__('Book link (slug)'))
                    ->helperText(__('Appears in the book site address. Leave empty to generate it from the title. Changing it breaks links already shared.'))
                    ->unique(ignoreRecord: true)
                    ->maxLength(191)
                    ->dehydrateStateUsing(fn (?string $state) => $state ? (app(\App\Services\BookSiteService::class)->slugify($state, 191) ?: null) : null),

                Forms\Components\Select::make('user_id')
                    ->label('المستخدم')
                    ->relationship('user', 'name')
                    ->required()
                    ->searchable(),
                
                Forms\Components\Select::make('book_language')
                    ->label('لغة الكتاب')
                    ->options(LanguageHelper::getLanguageOptionsForFormsEnglish())
                    ->required()
                    ->live(),

                // الكتاب المترجم: لغته الأصلية غير لغة النص المرفوع (ثروة الأمم بالعربية أصلها الإنجليزية)
                Forms\Components\Select::make('original_language')
                    ->label(__('Original language'))
                    ->options(fn () => \App\Support\Languages::options())
                    ->searchable()
                    ->placeholder(__('Same as the book language'))
                    ->helperText(__('For a translated book: the language it was first written in. Shown on the book page.')),

                Forms\Components\Select::make('categories')
                    ->label(__('Categories'))
                    ->relationship('categories', 'slug')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->name())
                    ->multiple()
                    ->preload(),

                // المؤلفون والمترجمون من جدول المؤلفين (اسم المؤلف في معلومات الكتاب يبقى نصًا للعرض)
                Forms\Components\Select::make('authors')
                    ->label(__('Authors'))
                    ->relationship('authors', 'slug')
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\Author $record) => $record->name('Arabic') . ($record->lifespan() ? ' (' . $record->lifespan() . ')' : ''))
                    ->searchable(['slug', 'names'])
                    ->multiple()
                    ->helperText(__('Linked authors get an author page listing their books. Add new authors from the Authors page.')),

                Forms\Components\Select::make('translators')
                    ->label(__('Translators'))
                    ->relationship('translators', 'slug')
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\Author $record) => $record->name('Arabic'))
                    ->searchable(['slug', 'names'])
                    ->multiple(),

                Forms\Components\Toggle::make('is_published')
                    ->label(__('Visible to visitors'))
                    ->helperText(__('Hidden books do not appear in the library, the home page or the sitemap, and their pages are not found for visitors. Managers still see them.'))
                    ->default(true),

                Forms\Components\Section::make(__('Volumes of one book'))
                    ->description(__('For a book in several volumes, each volume is added as its own book and linked here. Lists show the first volume only, with stacked covers; each volume page links to the others.'))
                    ->columns(2)
                    ->collapsible()
                    ->schema([
                        Forms\Components\Select::make('series_id')
                            ->label(__('Multi-volume book'))
                            ->relationship('series', 'title')
                            ->searchable()->preload()
                            ->createOptionForm([Forms\Components\TextInput::make('title')->label(__('Title'))->required()->maxLength(255)]),
                        Forms\Components\TextInput::make('volume_number')
                            ->label(__('Volume number'))
                            ->numeric()->minValue(1)->maxValue(999),
                    ]),

                Forms\Components\Toggle::make('featured')
                    ->label(__('Featured on the home page and the library'))
                    ->helperText(__('Shown to all visitors above the other books, with a "Featured" mark.'))
                    ->afterStateHydrated(fn ($component, $record) => $component->state((bool) $record?->featured_at))
                    ->dehydrated(false)
                    ->saveRelationshipsUsing(fn ($record, $state) => $record->update(['featured_at' => $state ? ($record->featured_at ?? now()) : null])),

                Forms\Components\Section::make(__('Publishing rights'))
                    ->description(__('Protected books publish only summaries, key points, articles and book information. The full text stays visible to book managers only.'))
                    ->columnSpanFull()
                    ->schema(\App\Support\RightsForm::fields('book_language', withHiddenChapters: true)),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['bookInfos', 'categories', 'series', 'categorySuggestion', 'people', 'authorSuggestion']))
            // الأحدث أولًا (كان بلا فرز فتظهر الكتب الجديدة في آخر صفحة)
            ->defaultSort('created_at', 'desc')
            ->columns([
                // عنوان الكتاب بلغته الأصلية والعنوان الفرعي تحته (البحث في العناوين بكل اللغات)
                Tables\Columns\TextColumn::make('book_title')
                    ->label(__('Book title'))
                    ->getStateUsing(fn (Book $record) => \App\Support\AdminBookInfo::display($record)?->title ?? '—')
                    ->description(fn (Book $record) => \App\Support\AdminBookInfo::display($record)?->subtitle)
                    // المرور على العنوان يعرض العنوان الأصلي حين يكون المعروض ترجمة
                    ->tooltip(fn ($record) => \App\Support\AdminBookInfo::originalTooltip($record))
                    ->searchable(query: fn ($query, string $search) => $query->whereHas('bookInfos', fn ($q) => $q
                        ->where('title', 'like', "%{$search}%")->orWhere('subtitle', 'like', "%{$search}%")->orWhere('author', 'like', "%{$search}%")))
                    ->weight('bold')
                    ->wrap()
                    ->extraHeaderAttributes(['style' => 'min-width: 22rem'])
                    ->extraCellAttributes(['style' => 'min-width: 22rem']),

                // الأعمدة الثانوية مخفية افتراضيًا، وتُظهر من زر الأعمدة أعلى الجدول
                Tables\Columns\TextColumn::make('book_identify')
                    ->label('معرف الكتاب')
                    ->fontFamily('mono')
                    ->size('xs')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('series.title')
                    ->label(__('Multi-volume book'))
                    ->description(fn (Book $record) => $record->volume_number ? __('Volume :n', ['n' => $record->volume_number]) : null)
                    ->placeholder('—')
                    ->toggleable(),

                Tables\Columns\IconColumn::make('featured_at')
                    ->label(__('Featured'))
                    ->state(fn (Book $record) => $record->featured_at !== null)
                    ->boolean()->trueIcon('heroicon-s-star')->falseIcon('heroicon-o-star')->trueColor('warning')->falseColor('gray')
                    ->action(fn (Book $record) => $record->update(['featured_at' => $record->featured_at ? null : now()]))
                    ->tooltip(__('Click to feature or unfeature')),

                // نقرة على التصنيفات تفتح نافذة صغيرة لتعديلها دون فتح صفحة الكتاب
                Tables\Columns\TextColumn::make('categories_list')
                    ->label(__('Categories'))
                    ->getStateUsing(fn (Book $record) => $record->categories->map->name()->all())
                    ->badge()
                    ->color('gray')
                    ->placeholder(__('Add category'))
                    ->tooltip(__('Click to edit the categories'))
                    ->action(
                        Tables\Actions\Action::make('editCategories')
                            ->modalHeading(fn (Book $record) => __('Categories') . ' · ' . (\App\Support\AdminBookInfo::display($record)?->title ?? $record->book_identify))
                            ->modalWidth('lg')
                            ->fillForm(fn (Book $record) => ['categories' => $record->categories->pluck('id')->all()])
                            ->form(fn (Book $record) => [self::categoriesCheckboxList()->required(false)
                                ->helperText($record->categorySuggestion
                                    ? __('AI suggestion: :categories', ['categories' => implode('، ', $record->categorySuggestion->names()) ?: __('No category fits')])
                                    : null)])
                            ->action(function (Book $record, array $data) {
                                self::applyCategories([$record->id], $data['categories'] ?? [], 'replace');
                                // حفظها المدير بنفسه: الاقتراح رُوجع
                                $record->categorySuggestion?->delete();
                                \Filament\Notifications\Notification::make()->success()->title(__('Categories saved.'))->send();
                            })
                    ),

                // اقتراح الذكاء الاصطناعي المنتظر للمراجعة (لا يظهر للزوار)
                Tables\Columns\TextColumn::make('category_suggestion')
                    ->label(__('AI suggestion'))
                    ->getStateUsing(fn (Book $record) => $record->categorySuggestion
                        ? ($record->categorySuggestion->names() ?: [__('No category fits')])
                        : null)
                    ->badge()
                    ->color('info')
                    ->icon('heroicon-o-sparkles')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('people_list')
                    ->label(__('Authors'))
                    ->getStateUsing(fn (Book $record) => $record->people
                        ->map(fn ($a) => $a->name('Arabic') . ($a->pivot->role === 'translator' ? ' · ' . __('translator') : ''))->all())
                    ->badge()
                    ->color('gray')
                    ->url(fn (Book $record) => ($a = $record->people->first()) ? AuthorResource::getUrl('edit', ['record' => $a]) : null)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('author_suggestion')
                    ->label(__('Suggested authors'))
                    ->getStateUsing(fn (Book $record) => $record->authorSuggestion
                        ? ($record->authorSuggestion->labels() ?: [__('No author found')])
                        : null)
                    ->badge()
                    ->color(fn ($state) => str_contains((string) $state, '(' . __('new') . ')') ? 'warning' : 'info')
                    ->icon('heroicon-o-sparkles')
                    ->toggleable(),

                // إظهار/إخفاء للزوار بنقرة واحدة
                Tables\Columns\ToggleColumn::make('is_published')
                    ->label(__('Visible to visitors'))
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('user.name')
                    ->label('المستخدم')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // اسم اللغة بلغتها (القيم المخزنة متفاوتة: ar / arabic / en)
                Tables\Columns\TextColumn::make('book_language')
                    ->label('لغة الكتاب')
                    ->formatStateUsing(function (?string $state) {
                        $site = app(\App\Services\BookSiteService::class);
                        $lang = $site->normalizeLanguage($state);

                        return $lang ? $site->nativeName($lang) : (string) $state;
                    })
                    ->badge()
                    ->color('gray'),
                
                Tables\Columns\TextColumn::make('rights_status')
                    ->label(__('Publishing rights'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'public_domain' => __('Public domain'),
                        'licensed' => __('Published with permission'),
                        default => __('Protected'),
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'public_domain', 'licensed' => 'success',
                        default => 'warning',
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('تاريخ التحديث')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('book_language')
                    ->label('لغة الكتاب')
                    ->options(LanguageHelper::getLanguageOptionsForFormsEnglish()),
                
                Tables\Filters\SelectFilter::make('rights_status')
                    ->label(__('Publishing rights'))
                    ->options(['protected' => __('Protected'), 'public_domain' => __('Public domain'), 'licensed' => __('Published with permission')]),

                Tables\Filters\SelectFilter::make('categories')
                    ->label(__('Categories'))
                    ->relationship('categories', 'slug')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->name())
                    ->multiple(),

                // الكتب التي لم تُصنَّف بعد: لتصنيفها دفعة بعد دفعة
                Tables\Filters\Filter::make('uncategorized')
                    ->label(__('Without a category'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereDoesntHave('categories')),

                Tables\Filters\Filter::make('no_author')
                    ->label(__('Without a linked author'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereDoesntHave('people')),

                Tables\Filters\Filter::make('has_author_suggestion')
                    ->label(__('Has an author suggestion'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('authorSuggestion')),

                // كتب لها اقتراح من الذكاء الاصطناعي ينتظر المراجعة
                Tables\Filters\Filter::make('has_suggestion')
                    ->label(__('Has an AI category suggestion'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('categorySuggestion')),

                Tables\Filters\TernaryFilter::make('is_published')
                    ->label(__('Visible to visitors')),

                Tables\Filters\TernaryFilter::make('featured')
                    ->label(__('Featured'))
                    ->queries(true: fn ($q) => $q->whereNotNull('featured_at'), false: fn ($q) => $q->whereNull('featured_at')),

                // لا يظهر في القوائم بعد: بلا غلاف أو بلا معلومات (الكتاب الجديد قبل معالجته الأولى)
                Tables\Filters\TernaryFilter::make('listed')
                    ->label(__('Shown in the book lists'))
                    ->queries(
                        true: fn ($q) => $q->listed(),
                        false: fn ($q) => $q->where(fn ($w) => $w->where('is_published', false)->orWhereDoesntHave('bookInfos')->orWhereDoesntHave('covers')),
                    ),

                // عولج: له معلومات كتاب أو تشغيلة معالجة
                Tables\Filters\TernaryFilter::make('processed')
                    ->label(__('Processed'))
                    ->queries(
                        true: fn ($q) => self::scopeProcessed($q, true),
                        false: fn ($q) => self::scopeProcessed($q, false),
                    ),

                Tables\Filters\SelectFilter::make('user_id')
                    ->label('المستخدم')
                    ->relationship('user', 'name'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ViewAction::make(),
                // حذف نهائي بكل الملفات والمخرجات (كان يحذف سجل الكتاب وحده ويترك الباقي يتيمًا)
                self::purgeAction(Tables\Actions\Action::make('purge')),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('hide')
                        ->label(__('Hide from visitors'))
                        ->icon('heroicon-o-eye-slash')
                        ->action(fn ($records) => $records->each->update(['is_published' => false]))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('show')
                        ->label(__('Show to visitors'))
                        ->icon('heroicon-o-eye')
                        ->action(fn ($records) => $records->each->update(['is_published' => true]))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('feature')
                        ->label(__('Feature'))
                        ->icon('heroicon-o-star')
                        ->action(fn ($records) => $records->each(fn ($b) => $b->featured_at || $b->update(['featured_at' => now()])))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('unfeature')
                        ->label(__('Unfeature'))
                        ->icon('heroicon-o-x-mark')
                        ->action(fn ($records) => $records->each->update(['featured_at' => null]))
                        ->deselectRecordsAfterCompletion(),
                ]),
                // أجزاء كتاب واحد: تُربط الكتب المحددة وتُرقَّم
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('groupVolumes')
                        ->label(__('Link as volumes of one book'))
                        ->icon('heroicon-o-rectangle-stack')
                        ->form(fn ($records) => [
                            Forms\Components\TextInput::make('title')->label(__('Title of the whole book'))->required()->maxLength(255)
                                ->default(\App\Support\AdminBookInfo::display($records?->first())?->title),
                            Forms\Components\Radio::make('order')->label(__('Volume numbers follow'))
                                ->options(['title' => __('The order of their titles (Volume 1, Volume 2…)'), 'added' => __('The order they were added')])
                                ->default('title')->required(),
                        ])
                        ->action(function ($records, array $data) {
                            $series = \App\Models\BookSeries::create(['title' => $data['title']]);
                            $records->load('bookInfos');
                            $ordered = $data['order'] === 'added'
                                ? $records->sortBy([['created_at', 'asc'], ['id', 'asc']])
                                : $records->sortBy(fn (Book $b) => \App\Models\BookSeries::sortKey((string) (\App\Support\AdminBookInfo::display($b)?->title ?? $b->book_identify)) . '#' . str_pad((string) $b->id, 10, '0', STR_PAD_LEFT));
                            $ordered->values()->each(fn (Book $b, $i) => $b->update(['series_id' => $series->id, 'volume_number' => $i + 1]));
                            \Filament\Notifications\Notification::make()->success()
                                ->title(__(':n volumes linked as «:title». Check the numbers in the Volume column.', ['n' => $ordered->count(), 'title' => $series->title]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('ungroupVolumes')
                        ->label(__('Unlink from the multi-volume book'))
                        ->icon('heroicon-o-scissors')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->update(['series_id' => null, 'volume_number' => null]))
                        ->deselectRecordsAfterCompletion(),
                ])->label(__('Volumes')),
                // تصنيف الكتب المحددة دفعة واحدة
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('addCategories')
                        ->label(__('Add categories'))
                        ->icon('heroicon-o-plus-circle')
                        ->modalWidth('lg')
                        ->modalDescription(__('The chosen categories are added; the books keep the categories they already have.'))
                        ->form([self::categoriesCheckboxList()])
                        ->action(fn ($records, array $data) => self::notifyCategories(
                            self::applyCategories($records->modelKeys(), $data['categories'], 'add'), $data['categories'], 'add'))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('removeCategories')
                        ->label(__('Remove categories'))
                        ->icon('heroicon-o-minus-circle')
                        ->modalWidth('lg')
                        ->modalDescription(__('Only the chosen categories are removed from the selected books.'))
                        ->form([self::categoriesCheckboxList()])
                        ->action(fn ($records, array $data) => self::notifyCategories(
                            self::applyCategories($records->modelKeys(), $data['categories'], 'remove'), $data['categories'], 'remove'))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('replaceCategories')
                        ->label(__('Replace categories'))
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->modalWidth('lg')
                        ->modalDescription(__('The selected books will have exactly the chosen categories; any other category they have is removed. Choose none to clear their categories.'))
                        ->form([self::categoriesCheckboxList()->required(false)])
                        ->action(fn ($records, array $data) => self::notifyCategories(
                            self::applyCategories($records->modelKeys(), $data['categories'] ?? [], 'replace'), $data['categories'] ?? [], 'replace'))
                        ->deselectRecordsAfterCompletion(),
                ])->label(__('Categories'))->icon('heroicon-o-tag'),
                // اقتراح التصنيفات بالذكاء الاصطناعي، ثم مراجعتها قبل الحفظ
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('suggestCategories')
                        ->label(__('Suggest categories with AI'))
                        ->icon('heroicon-o-sparkles')
                        ->modalWidth('lg')
                        ->modalDescription(__('The AI reads the title, author and summary of each book and suggests up to two categories. Nothing is saved to the books until you approve the suggestions.'))
                        ->form([
                            Forms\Components\Select::make('provider')
                                ->label(__('AI model'))
                                ->options(fn () => \App\Jobs\TranslateSourceBookInfoJob::providerOptions())
                                ->default(fn () => app(\App\Services\AiProcessorService::class)->defaultProvider())
                                ->required(),
                            Forms\Components\Toggle::make('only_uncategorized')
                                ->label(__('Skip books that already have a category'))
                                ->default(true),
                        ])
                        ->action(function ($records, array $data) {
                            $ids = $data['only_uncategorized']
                                ? $records->filter(fn (Book $b) => $b->categories->isEmpty())->modelKeys()
                                : $records->modelKeys();
                            if (! $ids) {
                                \Filament\Notifications\Notification::make()->warning()->title(__('All the selected books already have a category.'))->send();

                                return;
                            }
                            \App\Jobs\SuggestBookCategoriesJob::dispatchFor($ids, $data['provider']);
                            \Filament\Notifications\Notification::make()->success()
                                ->title(__('Suggestions requested for :n books.', ['n' => count($ids)]))
                                ->body(__('They appear in the «AI suggestion» column within a few minutes. Use the «Has an AI category suggestion» filter to review them.'))
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('approveSuggestions')
                        ->label(__('Approve AI suggestions'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->modalWidth('lg')
                        ->modalDescription(__('Only the selected books that have a suggestion are changed. Check the «AI suggestion» column first, and correct any book with the categories column before approving.'))
                        ->form([
                            Forms\Components\Radio::make('mode')
                                ->label(__('How to save'))
                                ->options(['add' => __('Add to the categories the book has'), 'replace' => __('Replace the categories the book has')])
                                ->default('add')
                                ->required(),
                        ])
                        ->action(function ($records, array $data) {
                            $n = self::approveSuggestions($records->modelKeys(), $data['mode']);
                            \Filament\Notifications\Notification::make()->success()->title(__('Approved the suggestions of :n books.', ['n' => $n]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('discardSuggestions')
                        ->label(__('Discard AI suggestions'))
                        ->icon('heroicon-o-x-circle')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $n = \App\Models\CategorySuggestion::whereIn('book_id', $records->modelKeys())->delete();
                            \Filament\Notifications\Notification::make()->success()->title(__('Discarded the suggestions of :n books.', ['n' => $n]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ])->label(__('AI categories'))->icon('heroicon-o-sparkles'),
                // المؤلفون: تحديدهم بالذكاء الاصطناعي وWikidata، ثم مراجعتهم قبل الحفظ
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('identifyAuthors')
                        ->label(__('Identify authors with AI'))
                        ->icon('heroicon-o-sparkles')
                        ->modalWidth('lg')
                        ->modalDescription(__('The AI recognizes the author and translator from the name forms in the book details, and Wikidata adds their dates, nationality and language. Nothing is saved until you approve.'))
                        ->form([
                            AuthorResource::providerSelect(),
                            Forms\Components\Toggle::make('only_unlinked')
                                ->label(__('Skip books that already have a linked author'))
                                ->default(true),
                        ])
                        ->action(function ($records, array $data) {
                            $ids = $data['only_unlinked']
                                ? $records->filter(fn (Book $b) => $b->people->isEmpty())->modelKeys()
                                : $records->modelKeys();
                            if (! $ids) {
                                \Filament\Notifications\Notification::make()->warning()->title(__('All the selected books already have a linked author.'))->send();

                                return;
                            }
                            \App\Jobs\IdentifyBookAuthorsJob::dispatchFor($ids, $data['provider']);
                            \Filament\Notifications\Notification::make()->success()
                                ->title(__('Author identification requested for :n books.', ['n' => count($ids)]))
                                ->body(__('The results appear in the «Suggested authors» column. With the local model this can take longer; use the «Has an author suggestion» filter to review them.'))
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('approveAuthors')
                        ->label(__('Approve author suggestions'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->modalWidth('lg')
                        ->modalDescription(__('«existing» links the book to an author already registered; «new» creates the author. Their biography and languages are then written in the background.'))
                        ->form([
                            Forms\Components\Radio::make('mode')
                                ->label(__('How to save'))
                                ->options(['add' => __('Add to the linked authors'), 'replace' => __('Replace the linked authors')])
                                ->default('add')
                                ->required(),
                            AuthorResource::providerSelect()->label(__('AI model for the biography and languages')),
                        ])
                        ->action(function ($records, array $data) {
                            [$books, $created, $authorIds] = app(\App\Services\Authors\AuthorService::class)->approve($records->modelKeys(), $data['mode'] === 'replace');
                            foreach ($authorIds as $id) {
                                \App\Jobs\AuthorLanguagesJob::dispatch($id, $data['provider']);
                            }
                            \Filament\Notifications\Notification::make()->success()
                                ->title(__('Approved the authors of :n books (:new new authors).', ['n' => $books, 'new' => $created]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('discardAuthors')
                        ->label(__('Discard author suggestions'))
                        ->icon('heroicon-o-x-circle')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $n = \App\Models\AuthorSuggestion::whereIn('book_id', $records->modelKeys())->delete();
                            \Filament\Notifications\Notification::make()->success()->title(__('Discarded the suggestions of :n books.', ['n' => $n]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ])->label(__('Authors'))->icon('heroicon-o-user-group'),
            ])
            ->paginationPageOptions([10, 25, 50, 100, 200])
            ->defaultPaginationPageOption(10);
    }

    /** مربعات اختيار التصنيفات (للنافذة الفردية والإجراءات الجماعية) */
    public static function categoriesCheckboxList(): Forms\Components\CheckboxList
    {
        return Forms\Components\CheckboxList::make('categories')
            ->label(__('Categories'))
            ->options(fn () => \App\Models\Category::ordered()->get()->mapWithKeys(fn ($c) => [$c->id => $c->name()])->all())
            ->columns(3)
            ->bulkToggleable()
            ->required();
    }

    /**
     * يطبّق التصنيفات على كتب كثيرة باستعلامات قليلة (لا كتابًا بعد كتاب).
     * add: يضيف ويبقي الموجود؛ remove: يزيل المختار فقط؛ replace: يجعلها المختارة فقط.
     * يعيد عدد الكتب.
     */
    public static function applyCategories(array $bookIds, array $categoryIds, string $mode): int
    {
        $bookIds = array_values(array_unique(array_map('intval', $bookIds)));
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        if (! $bookIds) {
            return 0;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($bookIds, $categoryIds, $mode) {
            foreach (array_chunk($bookIds, 500) as $chunk) {
                $pivot = fn () => \Illuminate\Support\Facades\DB::table('book_category')->whereIn('book_id', $chunk);

                if ($mode === 'remove') {
                    $pivot()->whereIn('category_id', $categoryIds)->delete();

                    continue;
                }
                if ($mode === 'replace') {
                    $categoryIds
                        ? $pivot()->whereNotIn('category_id', $categoryIds)->delete()
                        : $pivot()->delete();
                }
                $rows = [];
                foreach ($chunk as $bookId) {
                    foreach ($categoryIds as $categoryId) {
                        $rows[] = ['book_id' => $bookId, 'category_id' => $categoryId];
                    }
                }
                if ($rows) {
                    \Illuminate\Support\Facades\DB::table('book_category')->insertOrIgnore($rows);
                }
            }
        });

        // جدول الربط لا يطلق أحداث النموذج: تُبطَل الصفحات المخزنة هنا
        foreach ($bookIds as $bookId) {
            \App\Support\PageCache::bumpBook($bookId);
        }
        \App\Support\PageCache::bumpListing();

        return count($bookIds);
    }

    /**
     * يعتمد الاقتراحات: يحفظ تصنيفات كل كتاب له اقتراح ثم يحذف الاقتراح. الكتب ذات الاقتراح
     * نفسه تُحفظ معًا. اقتراح فارغ (لا يناسبه تصنيف) يُحذف فقط. يعيد عدد الكتب.
     */
    public static function approveSuggestions(array $bookIds, string $mode): int
    {
        $suggestions = \App\Models\CategorySuggestion::whereIn('book_id', $bookIds)->get();
        $groups = $suggestions->filter(fn ($s) => ! empty($s->category_ids))
            ->groupBy(fn ($s) => implode(',', collect($s->category_ids)->map(fn ($id) => (int) $id)->sort()->all()));
        foreach ($groups as $key => $group) {
            self::applyCategories($group->pluck('book_id')->all(), explode(',', $key), $mode === 'replace' ? 'replace' : 'add');
        }
        \App\Models\CategorySuggestion::whereIn('book_id', $suggestions->pluck('book_id'))->delete();

        return $suggestions->count();
    }

    private static function notifyCategories(int $books, array $categoryIds, string $mode): void
    {
        $names = \App\Models\Category::whereIn('id', $categoryIds)->orderBy('sort')->get()->map->name()->implode('، ');
        $title = match ($mode) {
            'add' => __('Added «:categories» to :n books.', ['categories' => $names, 'n' => $books]),
            'remove' => __('Removed «:categories» from :n books.', ['categories' => $names, 'n' => $books]),
            default => $names === ''
                ? __('Cleared the categories of :n books.', ['n' => $books])
                : __('The categories of :n books are now «:categories».', ['categories' => $names, 'n' => $books]),
        };
        \Filament\Notifications\Notification::make()->success()->title($title)->send();
    }

    /**
     * إجراء الحذف النهائي (للجدول ولصفحة التعديل): نافذة تأكيد تذكر ما سيُحذف بالأرقام،
     * وتطلب كتابة معرّف الكتاب حتى لا يُحذف كتاب بالخطأ.
     *
     * @template T of \Filament\Actions\Action|\Filament\Tables\Actions\Action
     * @param  T  $action
     * @return T
     */
    public static function purgeAction($action)
    {
        return $action
            ->label(__('Delete permanently'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->modalHeading(fn (Book $record) => __('Delete permanently') . ' · ' . $record->book_identify)
            ->modalDescription(function (Book $record) {
                $s = app(\App\Services\BookPurgeService::class)->summary($record);

                return __('This deletes the book and everything that belongs to it: :chapters chapter files, :outputs processing outputs, :covers covers, details in :languages languages:upload. It cannot be undone. To only take the book off the site, hide it instead.', [
                    'chapters' => $s['chapters'], 'outputs' => $s['outputs'], 'covers' => $s['covers'], 'languages' => $s['languages'],
                    'upload' => $s['upload'] ? __(', and the uploaded file') : '',
                ]);
            })
            ->form(fn (Book $record) => [
                Forms\Components\TextInput::make('confirm')
                    ->label(__('Type the book identifier to confirm: :id', ['id' => $record->book_identify]))
                    ->required()
                    ->in([$record->book_identify])
                    ->validationMessages(['in' => __('The identifier does not match.')]),
            ])
            ->modalSubmitActionLabel(__('Delete permanently'))
            ->action(function (Book $record, $action) {
                try {
                    app(\App\Services\BookPurgeService::class)->purge($record);
                } catch (\RuntimeException $e) {
                    \Filament\Notifications\Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }
                \Filament\Notifications\Notification::make()->title(__('The book and its files were deleted.'))->success()->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\BookInfosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit' => Pages\EditBook::route('/{record}/edit'),
        ];
    }

    /** عولج (true): له معلومات كتاب أو تشغيلة معالجة؛ لم يُعالج (false): لا هذا ولا ذاك */
    public static function scopeProcessed($query, bool $processed)
    {
        $runs = fn ($q) => $q->selectRaw('1')->from('processing_runs')->whereColumn('processing_runs.book_id', 'books.id');

        return $processed
            ? $query->where(fn ($w) => $w->whereHas('bookInfos')->orWhereExists($runs))
            : $query->whereDoesntHave('bookInfos')->whereNotExists($runs);
    }
}
