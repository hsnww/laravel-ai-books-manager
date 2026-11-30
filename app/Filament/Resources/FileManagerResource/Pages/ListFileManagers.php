<?php

namespace App\Filament\Resources\FileManagerResource\Pages;

use App\Filament\Resources\FileManagerResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use App\Models\FileManager;
use Illuminate\Database\Eloquent\Builder;

class ListFileManagers extends ListRecords
{
    protected static string $resource = FileManagerResource::class;

    public function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('sync_files')
                ->label(__('Sync Files'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('Confirm File Sync'))
                ->modalDescription(__('All file folders will be cleared and the database will be updated. Do you want to continue?'))
                ->modalSubmitActionLabel(__('Yes, sync files'))
                ->modalCancelActionLabel(__('Cancel'))
                ->action(function () {
                    try {
                        $fileManagerService = new \App\Services\FileManagerService();
                        $result = $fileManagerService->syncFiles();
                        
                        if ($result['success']) {
                            \Filament\Notifications\Notification::make()
                                ->title(__('Sync completed successfully'))
                                ->body($result['message'])
                                ->success()
                                ->send();
                        } else {
                            \Filament\Notifications\Notification::make()
                                ->title(__('Sync error'))
                                ->body($result['message'])
                                ->danger()
                                ->send();
                        }
                    } catch (\Exception $e) {
                        \Filament\Notifications\Notification::make()
                            ->title(__('Sync error'))
                            ->body(__('Error occurred during file sync') . ': ' . $e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('book_id')
                    ->label(__('Book ID'))
                    ->getStateUsing(function ($record) {
                        return self::extractBookIdFromPath($record->path);
                    })
                    // عمود محسوب: البحث في اسم المجلد (book_folder) لا في عمود غير موجود
                    ->searchable(query: fn ($query, string $search) => $query->where('book_folder', 'like', '%' . $search . '%'))
                    ->fontFamily('mono')
                    ->size('xs')
                    // مخفي افتراضيًا، ويُظهر من زر الأعمدة أعلى الجدول
                    ->toggleable(isToggledHiddenByDefault: true),
                // عنوان الكتاب بلغته الأصلية، والعنوان الفرعي تحته
                \Filament\Tables\Columns\TextColumn::make('book_title')
                    ->label(__('Book Title'))
                    ->searchable(query: fn ($query, string $search) => self::whereBookInfo($query, $search))
                    ->getStateUsing(fn ($record) => \App\Support\AdminBookInfo::display(FileManagerResource::bookFor($record))?->title
                        ?? (FileManagerResource::bookFor($record) ? __('Not specified') : __('No book record yet')))
                    ->description(fn ($record) => \App\Support\AdminBookInfo::display(FileManagerResource::bookFor($record))?->subtitle)
                    // المرور على العنوان يعرض العنوان الأصلي حين يكون المعروض ترجمة
                    ->tooltip(fn ($record) => \App\Support\AdminBookInfo::originalTooltip(FileManagerResource::bookFor($record)))
                    // كتاب مخفي عن الزوار: أيقونة عين مشطوبة بجانب العنوان
                    ->icon(fn ($record) => FileManagerResource::bookFor($record)?->is_published === false ? 'heroicon-o-eye-slash' : null)
                    ->iconColor('danger')
                    ->wrap()
                    // عمود العنوان والوصف تحته: عرض أدنى حتى لا يُضغط بين الأعمدة الأخرى
                    ->extraHeaderAttributes(['style' => 'min-width: 22rem'])
                    ->extraCellAttributes(['style' => 'min-width: 22rem'])
                    ->weight('bold')
                    ->color('primary'),
                // تصنيفات الكتاب (مخفي افتراضيًا، ويُظهر من زر الأعمدة)
                \Filament\Tables\Columns\TextColumn::make('book_categories')
                    ->label(__('Categories'))
                    ->getStateUsing(fn ($record) => FileManagerResource::bookFor($record)?->categories->map->name()->all() ?? [])
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                // لغة الكتاب المسجلة، مع تنبيه إن خالفت لغة النص المكتشفة
                \Filament\Tables\Columns\TextColumn::make('book_language')
                    ->label(__('Book language'))
                    ->getStateUsing(function ($record) {
                        $book = FileManagerResource::bookFor($record);
                        $site = app(\App\Services\BookSiteService::class);
                        $lang = $book ? $site->normalizeLanguage($book->book_language) : null;

                        return $lang ? $site->nativeName($lang) : '—';
                    })
                    ->description(function ($record) {
                        if ($record->folder !== 'extracted_texts') {
                            return null;
                        }
                        $site = app(\App\Services\BookSiteService::class);
                        $book = FileManagerResource::bookFor($record);
                        $detected = app(\App\Services\LanguageDetector::class)->detectBook((string) $record->book_folder);
                        if (! $detected || ($book && $site->normalizeLanguage($book->book_language) === $detected)) {
                            return null;
                        }

                        return '⚠ ' . __('Text looks like: :lang', ['lang' => $site->nativeName($detected)]);
                    })
                    ->badge()
                    ->color('gray'),
                \Filament\Tables\Columns\TextColumn::make('book_author')
                    ->label(__('Author'))
                    ->getStateUsing(function ($record) {
                        // البحث عن المؤلف عبر جدول books
                        $bookInfo = \App\Models\BookInfo::join('books', 'books_info.book_id', '=', 'books.id')
                            ->where('books.book_identify', $record->book_folder)
                            ->select('books_info.author')
                            ->first();
                        return $bookInfo ? $bookInfo->author : __('Not specified');
                    })
                    ->searchable(query: fn ($query, string $search) => self::whereBookInfo($query, $search))
                    ->toggleable(isToggledHiddenByDefault: true),
                \Filament\Tables\Columns\TextColumn::make('folder_type')
                    ->label(__('Folder Type'))
                    ->getStateUsing(function ($record) {
                        return match ($record->folder) {
                            'extracted_texts' => __('Extracted Texts'),
                            'processed_texts' => __('Processed Texts'),
                            default => $record->folder,
                        };
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        __('Extracted Texts') => 'success',
                        __('Processed Texts') => 'warning',
                        default => 'gray',
                    })
                    // مخفي افتراضيًا (فلتر نوع المجلد أعلى الجدول يكفي)
                    ->toggleable(isToggledHiddenByDefault: true),
                \Filament\Tables\Columns\TextColumn::make('file_count')
                    ->label(__('File Count'))
                    ->getStateUsing(function ($record) {
                        // ملفات الفصول: العدد الفعلي على القرص (لا يتأثر بتأخر السجلات)
                        if ($record->folder === 'extracted_texts' && $record->book_folder) {
                            return count(glob(storage_path('app/private/books/extracted_texts/' . basename($record->book_folder) . '/*.txt')) ?: []);
                        }

                        return FileManager::where('folder', $record->folder)
                            ->where('book_folder', $record->book_folder)
                            ->where('path', 'not like', '%backup_%')
                            ->count();
                    })
                    ->badge()
                    ->color('info'),
                \Filament\Tables\Columns\TextColumn::make('total_size')
                    ->label(__('Total Size'))
                    ->getStateUsing(function ($record) {
                        $totalSize = FileManager::where('folder', $record->folder)
                            ->where('book_folder', $record->book_folder)
                            ->where('path', 'not like', '%backup_%')
                            ->sum('size');
                        return number_format($totalSize) . ' bytes';
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                \Filament\Tables\Columns\TextColumn::make('last_modified')
                    ->label(__('Last Modified'))
                    ->getStateUsing(function ($record) {
                        $latestFile = FileManager::where('folder', $record->folder)
                            ->where('book_folder', $record->book_folder)
                            ->where('path', 'not like', '%backup_%')
                            ->orderBy('modified_at', 'desc')
                            ->first();
                        return $latestFile ? $latestFile->modified_at->format('Y-m-d H:i:s') : '-';
                    })
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('folder')
                    ->label(__('Folder Type'))
                    ->options([
                        'extracted_texts' => __('Extracted Texts'),
                        'processed_texts' => __('Processed Texts'),
                    ])
                    ->default('extracted_texts'),
            ])
            ->actions([
                // مجلدات قديمة لها ملفات فصول بلا سجل كتاب (فلا عنوان ولا لغة ولا حقوق، ولا تظهر في الموقع)
                \Filament\Tables\Actions\Action::make('create_book')
                    ->label(__('Create book record'))
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->visible(fn ($record) => $record->folder === 'extracted_texts' && $record->book_folder && ! FileManagerResource::bookFor($record))
                    ->modalHeading(fn ($record) => __('Create book record') . ' · ' . $record->book_folder)
                    ->modalDescription(__('This folder has chapter files but no book record, so it has no title, language or rights status and does not appear on the site.'))
                    ->modalWidth('2xl')
                    ->fillForm(function ($record) {
                        $detected = app(\App\Services\LanguageDetector::class)->detectBook((string) $record->book_folder);

                        return ['language' => app(\App\Services\BookSiteService::class)->code($detected ?? 'Arabic')];
                    })
                    ->form(fn ($record) => [
                        \Filament\Forms\Components\TextInput::make('title')
                            ->label(__('Book title'))
                            ->helperText(__('If the title has a colon, the part after it becomes the subtitle.'))
                            ->required()
                            ->maxLength(500),
                        \Filament\Forms\Components\Textarea::make('subtitle')->label(__('Subtitle'))->rows(2)->maxLength(500),
                        \Filament\Forms\Components\TextInput::make('author')->label(__('Author'))->maxLength(500),
                        \Filament\Forms\Components\Select::make('language')
                            ->label(__('Original language of the book'))
                            ->options(fn () => collect(app(\App\Services\BookSiteService::class)->knownLanguages())
                                ->mapWithKeys(fn ($native, $name) => [app(\App\Services\BookSiteService::class)->code($name) => $native])->all())
                            ->helperText(fn () => ($d = app(\App\Services\LanguageDetector::class)->detectBook((string) $record->book_folder))
                                ? __('Detected from the text: :lang', ['lang' => app(\App\Services\BookSiteService::class)->nativeName($d)])
                                : __('The language could not be detected from the text.'))
                            ->searchable()
                            ->required()
                            ->live(),
                        \Filament\Forms\Components\Fieldset::make(__('Publishing rights'))
                            ->columns(1)
                            ->schema(\App\Support\RightsForm::fields('language', withDeclaration: true)),
                    ])
                    ->action(function ($record, array $data) {
                        $site = app(\App\Services\BookSiteService::class);
                        $book = \App\Models\Book::create([
                            'book_identify' => basename((string) $record->book_folder),
                            'user_id' => auth()->id(),
                            'book_language' => $data['language'],
                            'rights_status' => $data['rights_status'] ?? 'protected',
                            'rights_death_year' => $data['rights_death_year'] ?? null,
                            'publisher' => $data['publisher'] ?? null,
                            'publication_year' => $data['publication_year'] ?? null,
                            'purchase_url' => $data['purchase_url'] ?? null,
                            'rights_note' => $data['rights_note'] ?? null,
                            'rights_confirmed_by' => auth()->id(),
                            'rights_confirmed_at' => now(),
                        ]);

                        [$title, $subtitle] = trim((string) ($data['subtitle'] ?? '')) !== ''
                            ? [trim($data['title']), trim($data['subtitle'])]
                            : \App\Models\BookInfo::splitTitle($data['title']);
                        \App\Models\BookInfo::create([
                            'book_id' => $book->id,
                            'title' => $title,
                            'subtitle' => $subtitle ?: null,
                            'author' => trim((string) ($data['author'] ?? '')),
                            'language' => $site->normalizeLanguage($data['language']) ?? 'Arabic',
                        ]);

                        \Filament\Notifications\Notification::make()->title(__('Book record created.'))->success()->send();
                    }),

                // تعديل العنوان والعنوان الفرعي والمؤلف (ينعكس على صفحة الكتاب والغلاف)
                \Filament\Tables\Actions\Action::make('edit_title')
                    ->label(__('Edit title'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn ($record) => (bool) FileManagerResource::bookFor($record))
                    ->modalHeading(fn ($record) => __('Book title') . ' · ' . $record->book_folder)
                    ->modalWidth('2xl')
                    ->fillForm(fn ($record) => \App\Support\BookTitleForm::fill(FileManagerResource::bookFor($record)))
                    ->form(fn ($record) => \App\Support\BookTitleForm::fields(FileManagerResource::bookFor($record)))
                    ->action(function ($record, array $data) {
                        $message = \App\Support\BookTitleForm::save(FileManagerResource::bookFor($record), $data);
                        \Filament\Notifications\Notification::make()->title($message)->success()->send();
                    }),

                \Filament\Tables\Actions\Action::make('view_folder')
                    ->label(__('View Files'))
                    ->icon('heroicon-o-folder-open')
                    ->color('primary')
                    ->url(function ($record) {
                        if ($record->book_folder) {
                            return route('filament.admin.resources.file-managers.folder', ['folder' => $record->book_folder]);
                        }
                        return '#';
                    }),
                
                \Filament\Tables\Actions\Action::make('manage_files')
                    ->label(__('Manage Files'))
                    ->icon('heroicon-o-folder')
                    ->color('success')
                    ->visible(fn ($record) => $record->folder === 'extracted_texts')
                    ->url(function ($record) {
                        if ($record->book_folder) {
                            return route('file-manager.show', ['bookId' => $record->book_folder]);
                        }
                        return '#';
                    })
                    ->openUrlInNewTab(),
                
                \Filament\Tables\Actions\Action::make('ai_processor')
                    ->label(__('AI Processing'))
                    ->icon('heroicon-o-cpu-chip')
                    ->color('warning')
                    ->visible(fn ($record) => $record->folder === 'extracted_texts')
                    ->url(function ($record) {
                        if ($record->book_folder) {
                            return route('ai-processor.show', ['bookId' => $record->book_folder]);
                        }
                        return '#';
                    })
                    ->openUrlInNewTab(),

                // حذف نهائي ينظّف كل البقايا: كتاب له سجل ← حذف الكتاب كاملًا (ملفات ومخرجات وأغلفة وسجلات)؛
                // مجلد بلا سجل (مكرر أو قديم) ← ملفاته وسجلات ملفاته
                \Filament\Tables\Actions\Action::make('delete_folder')
                    ->label(__('Delete permanently'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn ($record) => (bool) $record->book_folder)
                    ->modalHeading(fn ($record) => __('Delete permanently') . ' · ' . $record->book_folder)
                    ->modalDescription(function ($record) {
                        $purge = app(\App\Services\BookPurgeService::class);
                        if ($book = FileManagerResource::bookFor($record)) {
                            $s = $purge->summary($book);

                            return __('This deletes the book and everything that belongs to it: :chapters chapter files, :outputs processing outputs, :covers covers, details in :languages languages:upload. It cannot be undone. To only take the book off the site, hide it instead.', [
                                'chapters' => $s['chapters'], 'outputs' => $s['outputs'], 'covers' => $s['covers'], 'languages' => $s['languages'],
                                'upload' => $s['upload'] ? __(', and the uploaded file') : '',
                            ]);
                        }
                        $s = $purge->folderSummary((string) $record->book_folder);

                        return __('This folder has no book record (nothing on the site depends on it). Deleting it removes :chapters chapter files and :processed processed files:parts:upload, and their records. It cannot be undone.', [
                            'chapters' => $s['chapters'], 'processed' => $s['processed'],
                            'parts' => $s['parts'] ? __(', the PDF parts') : '',
                            'upload' => $s['upload'] ? __(', and the uploaded file') : '',
                        ]);
                    })
                    ->form(fn ($record) => [
                        \Filament\Forms\Components\TextInput::make('confirm')
                            ->label(__('Type the book identifier to confirm: :id', ['id' => $record->book_folder]))
                            ->required()
                            ->in([(string) $record->book_folder])
                            ->validationMessages(['in' => __('The identifier does not match.')]),
                    ])
                    ->modalSubmitActionLabel(__('Delete permanently'))
                    ->action(function ($record, $action) {
                        $purge = app(\App\Services\BookPurgeService::class);
                        try {
                            ($book = FileManagerResource::bookFor($record))
                                ? $purge->purge($book)
                                : $purge->purgeFolder((string) $record->book_folder);
                        } catch (\RuntimeException $e) {
                            \Filament\Notifications\Notification::make()->title($e->getMessage())->danger()->send();
                            $action->halt();
                        }
                        \Filament\Notifications\Notification::make()->title(__('Deleted, including all its files and records.'))->success()->send();
                    }),
            ]);
        // لا حذف جماعي: "الحذف من قاعدة البيانات" القديم كان يترك الملفات على القرص فتعيدها المزامنة
    }

    protected function getTableQuery(): Builder
    {
        // استخدام Eloquent Builder مع تجميع حسب book_folder
        return FileManager::query()
            ->select([
                'folder',
                'book_folder',
                \DB::raw('COUNT(*) as file_count'),
                \DB::raw('SUM(size) as total_size'),
                \DB::raw('MAX(modified_at) as last_modified'),
                \DB::raw('MIN(id) as id'),
                \DB::raw('MIN(path) as path')
            ])
            ->whereIn('folder', ['extracted_texts', 'processed_texts'])
            ->whereNotNull('book_folder')
            ->where('path', 'not like', '%backup_%')
            ->where('path', 'not like', '%uploads%')
            ->groupBy('folder', 'book_folder')
            ->orderBy('last_modified', 'desc');
    }

    /** مجلدات الكتب التي يطابق عنوانها أو عنوانها الفرعي أو مؤلفها نص البحث (بأي لغة)، أو اسم مجلدها */
    private static function whereBookInfo($query, string $search)
    {
        $ids = \App\Models\Book::whereHas('bookInfos', fn ($q) => $q->where('title', 'like', "%{$search}%")
            ->orWhere('subtitle', 'like', "%{$search}%")->orWhere('author', 'like', "%{$search}%"))
            ->pluck('book_identify');

        return $query->where(fn ($q) => $q->whereIn('book_folder', $ids)->orWhere('book_folder', 'like', '%' . $search . '%'));
    }

    /**
     * استخراج معرف الكتاب من المسار
     */
    public static function extractBookIdFromPath($path): ?string
    {
        // البحث عن معرف الكتاب في المسار
        if (preg_match('/book(\d+)_\d{8,}/', $path, $matches)) {
            return 'book' . $matches[1] . '_' . substr($matches[0], 4);
        }
        return null;
    }
}
