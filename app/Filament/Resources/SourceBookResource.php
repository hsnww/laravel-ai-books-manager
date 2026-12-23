<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SourceBookResource\Pages;
use App\Jobs\DownloadStandardEbookJob;
use App\Models\SourceBook;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * كتالوج كتب Standard Ebooks: تُجمع معلوماتها من زر "جمع كتب" في رأس الصفحة،
 * ثم "جلب النص" ينشئ الكتاب في النظام مقسمًا إلى فصوله وجاهزًا للمعالجة.
 */
class SourceBookResource extends Resource
{
    protected static ?string $model = SourceBook::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?int $navigationSort = 5;

    /** مصدر الكتب في هذا الجدول (LoveReadBookResource يرث الجدول نفسه لكتب LoveRead) */
    public static function source(): string
    {
        return 'standardebooks';
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->where('source', static::source());
    }

    public static function canAccess(): bool
    {
        return Gate::allows('manage-books');
    }

    public static function getNavigationGroup(): string
    {
        return __('File Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Standard Ebooks library');
    }

    public static function getModelLabel(): string
    {
        return __('Standard Ebooks book');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Standard Ebooks library');
    }

    public static function statusLabels(): array
    {
        return [
            'new' => __('Not downloaded'),
            'queued' => __('Queued'),
            'downloading' => __('Downloading'),
            'imported' => __('Imported'),
            'failed' => __('Failed'),
        ];
    }

    public static function siteStatusLabels(): array
    {
        return [
            'none' => __('Not imported'),
            'hidden' => __('Hidden from visitors'),
            'unlisted' => __('Published, not listed yet'),
            'listed' => __('Published'),
        ];
    }

    /** حالة الكتاب المستورد عند الزوار، بنفس شروط Book::scopeListed (منشور + معلومات + غلاف) */
    public static function siteStatus(SourceBook $r): string
    {
        $book = $r->book;

        return match (true) {
            ! $book => 'none',
            ! $book->is_published => 'hidden',
            $book->bookInfos->isEmpty() || ! $book->covers_exists => 'unlisted',
            default => 'listed',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['book' => fn ($q) => $q->with('bookInfos')->withExists('covers')]))
            ->poll(fn () => SourceBook::whereIn('status', ['queued', 'downloading'])->exists()
                || \App\Services\StandardEbooksService::status()['running'] ? '10s' : null)
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(__('Book title'))
                    ->description(fn (SourceBook $r) => $r->title_ar)
                    ->searchable(['title', 'title_ar'])
                    ->wrap(),
                Tables\Columns\TextColumn::make('authors')
                    ->label(__('Author'))
                    ->state(fn (SourceBook $r) => $r->authorNames())
                    ->description(fn (SourceBook $r) => $r->isTranslated()
                        ? __('Translated') . (($t = collect($r->translators)->pluck('name')->implode(', ')) ? ": {$t}" : '')
                        : null)
                    ->wrap(),
                // بعد الاستيراد يصبح سجل الكتاب هو المرجع (يُعدَّل من مورد الكتب)، فتُعرض قيمه هنا
                Tables\Columns\TextColumn::make('author_death_year')
                    ->label(__('Death year'))
                    ->state(fn (SourceBook $r) => $r->deathYear())
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('publication_year')
                    ->label(__('Publication year'))
                    ->state(fn (SourceBook $r) => $r->publicationYear())
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\IconColumn::make('public_domain')
                    ->label(__('Public domain'))
                    ->state(fn (SourceBook $r) => $r->book ? $r->book->fullTextPublic() : $r->isPublicDomain())
                    ->boolean()
                    ->tooltip(fn (SourceBook $r) => $r->book ? ($r->book->rights_note ?: null) : $r->public_domain_note),
                Tables\Columns\TextColumn::make('subjects')
                    ->label(__('Subjects'))
                    ->state(fn (SourceBook $r) => $r->subjectLabels())
                    ->badge()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('words')
                    ->label(__('Words'))
                    ->numeric()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => self::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'imported' => 'success',
                        'failed' => 'danger',
                        'queued', 'downloading' => 'warning',
                        default => 'gray',
                    })
                    ->tooltip(fn (SourceBook $r) => $r->error)
                    ->description(fn (SourceBook $r) => $r->progressNote()),
                // هل نُشر الكتاب المستورد للزوار؟ (الحالة أعلاه تخص الجلب فقط)
                Tables\Columns\TextColumn::make('site_status')
                    ->label(__('On the site'))
                    ->badge()
                    ->state(fn (SourceBook $r) => self::siteStatus($r))
                    ->formatStateUsing(fn ($state) => self::siteStatusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'listed' => 'success',
                        'unlisted' => 'warning',
                        'hidden' => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(fn ($state) => match ($state) {
                        'unlisted' => __('Published, but not in the book lists until it has a cover and book info.'),
                        default => null,
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label(__('Status'))->options(self::statusLabels()),
                Tables\Filters\SelectFilter::make('site_status')
                    ->label(__('On the site'))
                    ->options(self::siteStatusLabels())
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'none' => $query->whereDoesntHave('book'),
                        'hidden' => $query->whereHas('book', fn ($b) => $b->where('is_published', false)),
                        'unlisted' => $query->whereHas('book', fn ($b) => $b->where('is_published', true)
                            ->where(fn ($w) => $w->whereDoesntHave('bookInfos')->orWhereDoesntHave('covers'))),
                        'listed' => $query->whereHas('book', fn ($b) => $b->listed()),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('subject')
                    ->form([Forms\Components\TextInput::make('subject')->label(__('Subjects'))])
                    ->query(fn ($query, array $data) => filled($data['subject'] ?? null)
                        ? $query->whereJsonContains('subjects', $data['subject'])
                        : $query),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('single_page')
                    ->label(__('Single page'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (SourceBook $r) => $r->single_page_url, shouldOpenInNewTab: true),
                self::downloadAction(Tables\Actions\Action::make('download')),
                // قبل الاستيراد: تصحيح سنة الوفاة وسنة النشر (تحدد الملك العام وتُنقل إلى الكتاب عند الجلب)
                Tables\Actions\Action::make('edit_info')
                    ->label(__('Edit'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (SourceBook $r) => ! $r->book)
                    ->fillForm(fn (SourceBook $r) => $r->only(['author_death_year', 'publication_year']))
                    ->form([
                        Forms\Components\TextInput::make('author_death_year')->label(__('Death year'))
                            ->integer()->minValue(1)->maxValue((int) date('Y')),
                        Forms\Components\TextInput::make('publication_year')->label(__('Publication year'))
                            ->integer()->minValue(-3000)->maxValue((int) date('Y')),
                    ])
                    ->action(fn (SourceBook $record, array $data) => $record->update([
                        'author_death_year' => filled($data['author_death_year']) ? (int) $data['author_death_year'] : null,
                        'publication_year' => filled($data['publication_year']) ? (int) $data['publication_year'] : null,
                    ])),
                // بعد الاستيراد: التعديل في صفحة الكتاب نفسه، وما يُحفظ هناك يظهر في هذا الجدول
                Tables\Actions\Action::make('edit_book')
                    ->label(__('Edit book'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (SourceBook $r) => (bool) $r->book)
                    ->url(fn (SourceBook $r) => BookResource::getUrl('edit', ['record' => $r->book])),
                Tables\Actions\Action::make('arabic_info')
                    ->label(__('Create Arabic info'))
                    ->icon('heroicon-o-language')
                    ->color('gray')
                    ->visible(fn (SourceBook $r) => $r->status === 'imported' && $r->book && ! $r->hasArabicInfo())
                    ->modalDescription(__('The AI translates the title, author and the site description into Arabic in one small request, in the background. Ready within a minute.'))
                    ->form([self::providerField()])
                    ->action(function (SourceBook $record, array $data) {
                        \App\Jobs\TranslateSourceBookInfoJob::dispatchFor($record, $data['ai_provider']);
                        Notification::make()->title(__('Arabic info is being created in the background.'))->success()->send();
                    }),
                Tables\Actions\Action::make('process')
                    ->label(__('Process'))
                    ->icon('heroicon-o-sparkles')
                    ->color('success')
                    ->visible(fn (SourceBook $r) => $r->status === 'imported' && $r->book)
                    ->url(fn (SourceBook $r) => route('ai-processor.show', $r->book->book_identify)),
            ])
            ->bulkActions([
                self::downloadAction(Tables\Actions\BulkAction::make('download_selected')),
                Tables\Actions\BulkAction::make('arabic_info_selected')
                    ->label(__('Create Arabic info'))
                    ->icon('heroicon-o-language')
                    ->modalDescription(__('For the selected imported books that have no Arabic info yet. Runs in the background.'))
                    ->form([self::providerField()])
                    ->action(function (Collection $records, array $data) {
                        $records->load('book.bookInfos');
                        $todo = $records->filter(fn (SourceBook $r) => $r->status === 'imported' && $r->book && ! $r->hasArabicInfo());
                        $todo->each(fn (SourceBook $r) => \App\Jobs\TranslateSourceBookInfoJob::dispatchFor($r, $data['ai_provider']));
                        Notification::make()
                            ->title(__('Arabic info is being created in the background.') . ' (' . $todo->count() . ')')
                            ->color($todo->isNotEmpty() ? 'success' : 'warning')
                            ->send();
                    }),
                Tables\Actions\DeleteBulkAction::make()
                    ->label(__('Remove from list')),
            ]);
    }

    /** اختيار المساعد الذي يكتب معلومات الكتاب بالعربية (Claude أو Gemini أو النموذج المحلي) */
    public static function providerField(): Forms\Components\Select
    {
        $options = \App\Jobs\TranslateSourceBookInfoJob::providerOptions();
        $default = app(\App\Services\AiProcessorService::class)->defaultProvider();

        return Forms\Components\Select::make('ai_provider')
            ->label(__('AI assistant for the Arabic info'))
            ->options($options)
            ->default(array_key_exists((string) $default, $options) ? $default : array_key_first($options))
            ->selectablePlaceholder(false)
            ->required();
    }

    /** "جلب النص" لكتاب أو لعدة كتب (توزَّع المهام زمنيًا بفترة الاسترخاء) */
    private static function downloadAction(Tables\Actions\Action|Tables\Actions\BulkAction $action): Tables\Actions\Action|Tables\Actions\BulkAction
    {
        $single = $action instanceof Tables\Actions\Action;

        return $action
            ->label(__('Fetch text'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('primary')
            ->modalHeading(__('Fetch the book text'))
            ->modalDescription(__('The text is downloaded with ##### before every heading, the book is created and split into chapters automatically, and it becomes ready for processing.'))
            ->form(array_values(array_filter([
                $single ? null : Forms\Components\TextInput::make('delay')
                    ->label(__('Pause between books (seconds)'))
                    ->numeric()->minValue(0)->maxValue(600)->default(15)->required(),
                self::providerField(),
                Forms\Components\Checkbox::make('rights_declaration')
                    ->label(__('I confirm that the publishing rights above are correct, and I am responsible for this upload.'))
                    ->helperText(__('Books whose authors died more than 70 years ago are marked public domain; translated books and unknown death years stay protected until you review them.'))
                    ->accepted(),
            ])))
            ->visible($single ? fn (SourceBook $r) => in_array($r->status, ['new', 'failed'], true) : true)
            // لكل نوع دالته: Filament يصنع Collection فارغة لمعامل $records غير الموجود في زر الصف
            ->action($single
                ? fn (SourceBook $record, array $data) => self::queueDownloads(collect([$record]), $data)
                : fn (Collection $records, array $data) => self::queueDownloads($records, $data));
    }

    /** يحجز الكتب ويضيفها إلى طابور الجلب، ويخبر المستخدم متى يبدأ ومتى ينتهي تقريبًا */
    public static function queueDownloads(\Illuminate\Support\Collection $records, array $data): void
    {
        $delay = (int) ($data['delay'] ?? 0);
        $queued = 0;
        $last = now();

        foreach ($records as $book) {
            // حجز ذري: لا يُضاف الكتاب إلى الطابور إلا إن كان "لم يُجلب" أو "فشل" لحظة الضغط،
            // فالضغط المكرر (أو من نافذتين/مستخدمين معًا) لا ينشئ مهمة ثانية ولا كتابًا مكررًا
            $at = now()->addSeconds($queued * $delay);
            $claimed = SourceBook::whereKey($book->id)
                ->whereIn('status', ['new', 'failed'])
                ->update(['status' => 'queued', 'error' => null, 'scheduled_at' => $at, 'started_at' => null]);
            if (! $claimed) {
                continue;
            }
            // المساعد المختار لمعلومات الكتاب العربية بعد الاستيراد
            if (filled($data['ai_provider'] ?? null)) {
                $book->refresh()->update(['raw' => array_merge($book->raw ?? [], ['ai_provider' => $data['ai_provider']])]);
            }
            $book->isLoveRead()
                ? \App\Jobs\DownloadLoveReadBookJob::dispatch($book->id, auth()->id())->delay($at)
                : DownloadStandardEbookJob::dispatch($book->id, auth()->id())->delay($at);
            $last = $at;
            $queued++;
        }

        $skipped = $records->count() - $queued;
        $lines = [];
        if ($queued) {
            $lines[] = $records->first()?->isLoveRead()
                ? __('Runs in the background. The status column changes: Queued → Downloading (page by page) → Imported. About one second per page of the site.')
                : __('Runs in the background. The status column changes: Queued → Downloading → Imported. Each book usually takes under a minute.');
            if ($queued > 1) {
                $lines[] = __('The last book starts :time.', ['time' => $last->diffForHumans()]);
            }
        }
        if ($skipped) {
            $lines[] = __(':count skipped: already queued, downloading or imported.', ['count' => $skipped]);
        }

        Notification::make()
            ->title($queued
                ? __('Queued for download: :count', ['count' => $queued])
                : __('Nothing was queued.'))
            ->body(implode("\n", $lines) ?: null)
            ->color($queued ? 'success' : 'warning')
            ->icon($queued ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
            ->send();
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make(__('Book'))->columns(2)->schema([
                Infolists\Components\TextEntry::make('title')->label(__('Book title')),
                Infolists\Components\TextEntry::make('title_ar')->label(__('Arabic title (machine translation)'))->placeholder('—'),
                Infolists\Components\TextEntry::make('author_names')->label(__('Author'))->state(fn (SourceBook $r) => $r->authorNames()),
                Infolists\Components\TextEntry::make('author_life')->label(__('Author lifetime'))
                    ->state(fn (SourceBook $r) => collect($r->authors)->map(fn ($a) => trim(($a['birth'] ?? '?') . ' - ' . ($a['death'] ?? '?')))->implode('، '))
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('translator_names')->label(__('Translator'))
                    ->state(fn (SourceBook $r) => collect($r->translators)->pluck('name')->implode('، '))->placeholder('—'),
                Infolists\Components\TextEntry::make('publication_year')->label(__('Publication year'))->placeholder('—'),
                Infolists\Components\TextEntry::make('subjects')->label(__('Subjects'))->badge(),
                Infolists\Components\TextEntry::make('collections')->label(__('Collections'))->badge()->placeholder('—'),
                Infolists\Components\TextEntry::make('words')->label(__('Words'))->numeric()->placeholder('—'),
                Infolists\Components\TextEntry::make('public_domain_note')->label(__('Public domain'))->placeholder('—'),
                Infolists\Components\TextEntry::make('short_description_ar')->label(__('Short description (machine translation)'))->placeholder('—')->columnSpanFull(),
                Infolists\Components\TextEntry::make('description')->label(__('Description'))->placeholder('—')->columnSpanFull(),
            ]),
            Infolists\Components\Section::make(__('Links'))->columns(1)->schema([
                Infolists\Components\TextEntry::make('url')->label(__('Book page'))->url(fn ($state) => $state, true),
                Infolists\Components\TextEntry::make('single_page_url')->label(__('Single page'))->url(fn ($state) => $state, true),
                Infolists\Components\TextEntry::make('error')->label(__('Error'))->color('danger')->visible(fn ($state) => filled($state)),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSourceBooks::route('/'),
        ];
    }
}
