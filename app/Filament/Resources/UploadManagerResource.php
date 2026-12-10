<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UploadManagerResource\Pages;
use App\Models\FileManager;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Actions\Action;
use Filament\Notifications\Notification;
use App\Models\Book;
use App\Models\BookInfo;
use Illuminate\Support\Facades\Storage;

class UploadManagerResource extends Resource
{
    protected static ?string $model = FileManager::class;

    protected static ?string $navigationIcon = 'heroicon-o-cloud-arrow-up';
    protected static ?string $navigationGroup = null;
    protected static ?string $navigationLabel = null;

    protected static ?string $modelLabel = null;

    protected static ?string $pluralModelLabel = null;

    public static function getNavigationGroup(): string
    {
        return __('File Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Upload Files');
    }

    public static function getModelLabel(): string
    {
        return __('Uploaded File');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Uploaded Files');
    }

    // إعدادات مخصصة لرفع الملفات
    /** بالكيلوبايت، من config/uploads.php (نفس حد Livewire) */
    protected static function getUploadMaxFileSize(): int
    {
        return config('uploads.pdf_max_mb') * 1024;
    }

    protected static function getUploadAcceptedFileTypes(): array
    {
        return [
            'application/pdf',
            'text/plain',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/epub+zip',
        ];
    }

    // تجاوز إعدادات Filament الافتراضية
    protected static function getUploadValidationRules(): array
    {
        return [
            'file_path' => [
                'required',
                'file',
                'mimes:pdf,txt,docx,epub',
                'max:' . static::getUploadMaxFileSize(),
            ],
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\FileUpload::make('file_path')
                    ->label(__('Choose a book file'))
                    ->acceptedFileTypes(static::getUploadAcceptedFileTypes())
                    ->required()
                    ->helperText(__('PDF (scanned or digital) or a text book: TXT, Word (.docx) or EPUB. Maximum :size MB.', ['size' => config('uploads.pdf_max_mb')]))
                    ->storeFileNamesIn('original_name')
                    ->disk('books')
                    ->directory('temp')
                    ->visibility('private')
                    ->preserveFilenames(false)
                    ->maxFiles(1)
                    ->minSize(1)
                    ->maxSize(static::getUploadMaxFileSize()), // استخدام الإعداد المخصص
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('folder', 'uploads'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                // عنوان الكتاب (بلغته الأصلية) والعنوان الفرعي، بدل اسم الملف وحده (book8135_2025…)
                Tables\Columns\TextColumn::make('book_title')
                    ->label(__('Book title'))
                    ->getStateUsing(fn (FileManager $record) => \App\Support\AdminBookInfo::display(self::bookFor($record))?->title
                        ?? (self::bookFor($record) ? __('Not specified') : __('No book record yet')))
                    ->description(fn (FileManager $record) => \App\Support\AdminBookInfo::display(self::bookFor($record))?->subtitle)
                    // المرور على العنوان يعرض العنوان الأصلي حين يكون المعروض ترجمة
                    ->tooltip(fn ($record) => \App\Support\AdminBookInfo::originalTooltip(self::bookFor($record)))
                    ->searchable(query: function ($query, string $search) {
                        $ids = Book::whereHas('bookInfos', fn ($q) => $q->where('title', 'like', "%{$search}%")
                            ->orWhere('subtitle', 'like', "%{$search}%")->orWhere('author', 'like', "%{$search}%"))
                            ->pluck('book_identify')->all();

                        return $query->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                            ->orWhereIn(\DB::raw("SUBSTRING_INDEX(SUBSTRING_INDEX(path, '/', -1), '.', 1)"), $ids ?: ['']));
                    })
                    ->color(fn (FileManager $record) => \App\Support\AdminBookInfo::display(self::bookFor($record)) ? 'primary' : 'gray')
                    ->weight('bold')
                    ->wrap()
                    // عمود العنوان والوصف تحته: عرض أدنى حتى لا يُضغط بين الأعمدة الأخرى
                    ->extraHeaderAttributes(['style' => 'min-width: 22rem'])
                    ->extraCellAttributes(['style' => 'min-width: 22rem']),
                Tables\Columns\TextColumn::make('book_language')
                    ->label(__('Book language'))
                    ->getStateUsing(function (FileManager $record) {
                        $book = self::bookFor($record);
                        $site = app(\App\Services\BookSiteService::class);
                        $lang = $book ? $site->normalizeLanguage($book->book_language) : null;

                        return $lang ? $site->nativeName($lang) : '—';
                    })
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('name')
                    ->label(__('File Name'))
                    ->fontFamily('mono')
                    ->size('xs')
                    ->searchable()
                    ->sortable()
                    // مخفي افتراضيًا، ويُظهر من زر الأعمدة أعلى الجدول
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('size')
                    ->label(__('File Size'))
                    ->formatStateUsing(fn ($state) => number_format($state) . ' bytes')
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('File Type'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pdf' => 'danger',
                        'txt' => 'success',
                        'docx' => 'info',
                        'epub' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('folder')
                    ->label(__('File Folder'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('modified_at')
                    ->label(__('Last Modified'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label(__('File Type Filter'))
                    ->options([
                        'pdf' => 'PDF',
                        'txt' => 'TXT',
                        'docx' => 'Word',
                        'epub' => 'EPUB',
                    ]),
                // استُورد: له سجل كتاب (يُنشأ عند أول استيراد أو استخراج)
                Tables\Filters\TernaryFilter::make('imported')
                    ->label(__('Imported'))
                    ->queries(
                        true: fn ($q) => self::scopeImported($q, true),
                        false: fn ($q) => self::scopeImported($q, false),
                    ),
            ])
            ->actions([
                // عرض بيانات الملف المرفوع (كان يعرض نموذج الرفع نفسه). لا "تعديل": تغيير ملف كتاب
                // مرفوع غير مدعوم، وبيانات الكتاب تُعدّل من "تعديل العنوان".
                Tables\Actions\ViewAction::make()
                    ->modalHeading(fn (FileManager $record) => \App\Support\AdminBookInfo::display(self::bookFor($record))?->title ?? $record->name)
                    ->form([]) // لا نموذج الرفع
                    ->infolist(fn (FileManager $record) => self::fileDetails($record))
                    ->extraModalFooterActions(fn (Tables\Actions\ViewAction $action, FileManager $record) => [
                        $action->makeModalAction('open_file')
                            ->label(__('Open the file'))
                            ->icon('heroicon-o-arrow-top-right-on-square')
                            ->url(route('book-files.show', ltrim((string) $record->path, '/')))
                            ->openUrlInNewTab(),
                    ]),

                // تعديل العنوان والعنوان الفرعي والمؤلف ولغة الكتاب (للكتب التي لها سجل)
                Action::make('edit_title')
                    ->label(__('Edit title'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (FileManager $record) => (bool) self::bookFor($record))
                    ->modalHeading(fn (FileManager $record) => __('Book title') . ' · ' . self::bookIdentify($record))
                    ->modalWidth('2xl')
                    ->fillForm(fn (FileManager $record) => \App\Support\BookTitleForm::fill(self::bookFor($record)))
                    ->form(fn (FileManager $record) => \App\Support\BookTitleForm::fields(self::bookFor($record)))
                    ->action(function (FileManager $record, array $data) {
                        $message = \App\Support\BookTitleForm::save(self::bookFor($record), $data);
                        \Filament\Notifications\Notification::make()->title($message)->success()->send();
                    }),
                
                // معالجة PDF: ينشئ سجل الكتاب (أول مرة) ثم ينتقل إلى صفحة التقسيم واختيار محرك القراءة
                // (بدل "استخراج النصوص" القديم الذي كان يقرأ الكتاب كله دفعة واحدة بالقارئ المجاني)
                self::bookAction('process_pdf', __('Process PDF'), 'heroicon-o-scissors', ['pdf'], __('Continue to PDF processing'), 'book-split.show'),

                // كتاب نصي (txt / docx / epub): لا قراءة آلية، بل تقسيم النص إلى فصول مباشرة
                // بعد نجاح الاستيراد (للكتاب ملفات فصول) يُخفى ويحل محله رابط المعالجة الذكية، فلا يُكرَّر الاستيراد
                self::bookAction('import_text', __('Import text'), 'heroicon-o-document-text', ['txt', 'docx', 'epub'], __('Continue to text splitting'), 'book-import.show')
                    ->visible(fn (FileManager $record) => in_array($record->type, ['txt', 'docx', 'epub'], true) && ! self::imported($record)),

                Action::make('ai_processing')
                    ->label(__('AI Processing'))
                    ->icon('heroicon-o-cpu-chip')
                    ->color('success')
                    ->visible(fn (FileManager $record) => in_array($record->type, ['txt', 'docx', 'epub'], true) && self::imported($record))
                    ->url(fn (FileManager $record) => route('ai-processor.show', self::bookIdentify($record))),
                
                // إجراء عرض PDF
                Action::make('view_pdf')
                    ->label(__('View PDF'))
                    ->icon('heroicon-o-document')
                    ->color('primary')
                    ->visible(fn (FileManager $record) => $record->type === 'pdf')
                    ->url(fn (FileManager $record) => route('pdf-viewer.show', $record->id))
                    ->openUrlInNewTab(),
                

                

                

                
                // حذف مع حذف الملف الفعلي
                Tables\Actions\DeleteAction::make('delete_with_file')
                    ->label(__('Delete'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->action(function (FileManager $record) {
                        try {
                            // حذف الملف الفعلي
                            $filePath = storage_path('app/private/books/' . $record->path);
                            
                            if (file_exists($filePath)) {
                                unlink($filePath);
                            }
                            
                            // حذف من قاعدة البيانات
                            $record->delete();
                            
                            Notification::make()
                                ->title(__('File deleted successfully'))
                                ->success()
                                ->send();
                                
                        } catch (\Exception $e) {
                            Notification::make()
                                ->title(__('Error deleting file'))
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // حذف عادي (من قاعدة البيانات فقط)
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('حذف من قاعدة البيانات'),
                    
                    // حذف مع حذف الملف الفعلي
                    Tables\Actions\BulkAction::make('delete_with_file')
                        ->label(__('Delete'))
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->action(function ($records) {
                            $deletedCount = 0;
                            $errors = [];
                            
                            foreach ($records as $record) {
                                try {
                                    // حذف الملف الفعلي
                                    $filePath = storage_path('app/private/books/' . $record->path);
                                    
                                    if (file_exists($filePath)) {
                                        unlink($filePath);
                                    }
                                    
                                    // حذف من قاعدة البيانات
                                    $record->delete();
                                    $deletedCount++;
                                    
                                } catch (\Exception $e) {
                                    $errors[] = __("Error deleting file") . " {$record->name}: " . $e->getMessage();
                                }
                            }
                            
                            $message = __("Files deleted") . " {$deletedCount} " . __("files successfully");
                            if (!empty($errors)) {
                                $message .= "\n" . implode("\n", $errors);
                            }
                            
                            Notification::make()
                                ->title(__('Files deleted'))
                                ->body($message)
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUploadManagers::route('/'),
            'create' => Pages\CreateUploadManager::route('/create'),
        ];
    }

    /**
     * إجراء ينشئ سجل الكتاب (أول مرة، بنافذة العنوان والمؤلف واللغة) ثم ينتقل إلى صفحة التقسيم المناسبة.
     *
     * @param  array<int, string>  $types  أنواع الملفات التي يظهر لها
     */
    private static function bookAction(string $name, string $label, string $icon, array $types, string $submitLabel, string $route): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('success')
            ->visible(fn (FileManager $record) => in_array($record->type, $types, true))
            // نافذة بيانات الكتاب تظهر فقط إن لم يكن للكتاب سجل بعد
            ->modalHidden(fn (FileManager $record) => Book::where('book_identify', self::bookIdentify($record))->exists())
            ->modalHeading(__('Book details'))
            ->modalDescription(__('These details appear on the book page. You can change them later.'))
            ->modalSubmitActionLabel($submitLabel)
            ->fillForm(fn (FileManager $record) => [
                'title' => self::titleFromFileName($record->name),
                'language' => 'ar',
            ])
            ->form([
                Forms\Components\TextInput::make('title')
                    ->label(__('Book title'))
                    ->required()
                    ->maxLength(500),
                Forms\Components\Textarea::make('subtitle')
                    ->label(__('Subtitle'))
                    ->helperText(__('Optional. If the title has a colon, the part after it is moved here automatically.'))
                    ->rows(2)
                    ->maxLength(500),
                Forms\Components\TextInput::make('author')
                    ->label(__('Author'))
                    ->maxLength(500),
                Forms\Components\Select::make('language')
                    ->label(__('Book language'))
                    // كل لغات المنصة (رمز ← الاسم بلغته): ar، en، ru، fr...
                    ->options(fn () => collect(app(\App\Services\BookSiteService::class)->knownLanguages())
                        ->mapWithKeys(fn ($native, $name) => [app(\App\Services\BookSiteService::class)->code($name) => $native])
                        ->all())
                    ->searchable()
                    ->required()
                    ->live(),
                Forms\Components\Fieldset::make(__('Publishing rights'))
                    ->columns(1)
                    ->schema(\App\Support\RightsForm::fields('language', withDeclaration: true)),
            ])
            ->action(function (FileManager $record, array $data, $livewire) use ($name, $route) {
                $identify = self::bookIdentify($record);

                // صفحة قديمة مفتوحة قبل الاستيراد: لا نعيد الاستيراد، بل ننتقل إلى المعالجة الذكية
                if ($name === 'import_text' && self::imported($record)) {
                    $livewire->redirect(route('ai-processor.show', $identify));

                    return;
                }

                $book = Book::firstOrCreate(
                    ['book_identify' => $identify],
                    [
                        'user_id' => auth()->id(),
                        'book_language' => $data['language'] ?? 'ar',
                        // حالة الحقوق وإقرار الرافع بها (الافتراضي: محمي)
                        'rights_status' => $data['rights_status'] ?? 'protected',
                        'rights_death_year' => $data['rights_death_year'] ?? null,
                        'publisher' => $data['publisher'] ?? null,
                        'publication_year' => $data['publication_year'] ?? null,
                        'purchase_url' => $data['purchase_url'] ?? null,
                        'rights_note' => $data['rights_note'] ?? null,
                        'rights_confirmed_by' => auth()->id(),
                        'rights_confirmed_at' => now(),
                    ]
                );

                if (! empty($data['title']) && ! $book->bookInfos()->exists()) {
                    // "العنوان: الوصف" ← عنوان + عنوان فرعي (إن لم يُكتب عنوان فرعي صراحة)
                    [$title, $subtitle] = BookInfo::splitTitle($data['title']);
                    if (trim((string) ($data['subtitle'] ?? '')) !== '') {
                        [$title, $subtitle] = [trim($data['title']), trim($data['subtitle'])];
                    }

                    BookInfo::create([
                        'book_id' => $book->id,
                        'title' => $title,
                        'subtitle' => $subtitle ?: null,
                        'author' => trim($data['author'] ?? ''),
                        'language' => app(\App\Services\BookSiteService::class)->normalizeLanguage($data['language'] ?? 'ar') ?? 'Arabic',
                    ]);
                }

                $livewire->redirect(route($route, $identify));
            });
    }

    /** الملفات التي لها سجل كتاب (true) أو ليس لها (false): اسم الملف بلا امتداد هو book_identify */
    public static function scopeImported($query, bool $imported)
    {
        $sub = fn ($q) => $q->selectRaw('1')->from('books')
            ->whereRaw("books.book_identify = SUBSTRING_INDEX(SUBSTRING_INDEX(file_managers.path, '/', -1), '.', 1)");

        return $imported ? $query->whereExists($sub) : $query->whereNotExists($sub);
    }

    /** هل استُورد نص الكتاب بنجاح: له سجل وملفات فصول (محفوظ لكل طلب، فالجدول يسأل عن كل صف أكثر من مرة) */
    private static function imported(FileManager $record): bool
    {
        static $cache = [];
        $identify = self::bookIdentify($record);

        return $cache[$identify] ??= Book::where('book_identify', $identify)->exists()
            && app(\App\Services\ChapterFilesService::class)->files($identify) !== [];
    }

    /** بيانات الملف المرفوع وكتابه (نافذة "عرض") */
    public static function fileDetails(FileManager $record): array
    {
        $book = self::bookFor($record);
        $info = \App\Support\AdminBookInfo::display($book);
        $site = app(\App\Services\BookSiteService::class);
        $language = $book ? $site->normalizeLanguage($book->book_language) : null;
        $bytes = (int) $record->size;
        $size = $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
        $entry = fn (string $key, string $label, $value) => \Filament\Infolists\Components\TextEntry::make($key)
            ->label($label)->state($value)->placeholder('—');

        return [
            \Filament\Infolists\Components\Section::make(__('Book'))->columns(2)->schema([
                $entry('d_title', __('Book title'), $info?->title ?? __('No book record yet'))->columnSpanFull(),
                $entry('d_subtitle', __('Subtitle'), $info?->subtitle)->columnSpanFull(),
                $entry('d_author', __('Author'), $info?->author),
                $entry('d_language', __('Book language'), $language ? $site->nativeName($language) : null),
                $entry('d_categories', __('Categories'), $book?->categories()->get()->map->name()->implode('، ')),
                $entry('d_visible', __('Visible to visitors'), $book ? ($book->is_published ? __('Yes') : __('No')) : null),
            ]),
            \Filament\Infolists\Components\Section::make(__('File'))->columns(2)->schema([
                $entry('d_name', __('File Name'), $record->name)->columnSpanFull(),
                $entry('d_type', __('File Type'), strtoupper((string) $record->type)),
                $entry('d_size', __('File Size'), $size),
                $entry('d_uploaded', __('Uploaded on'), optional($record->created_at)->format('Y-m-d H:i')),
                $entry('d_id', __('Book ID'), self::bookIdentify($record)),
            ]),
        ];
    }

    /** سجل الكتاب لهذا الملف المرفوع (مخزن مؤقتًا: الجدول يسأل عنه لكل عمود) */
    public static function bookFor(FileManager $record): ?Book
    {
        static $cache = [];
        $id = self::bookIdentify($record);

        return array_key_exists($id, $cache)
            ? $cache[$id]
            : $cache[$id] = Book::with('bookInfos')->where('book_identify', $id)->first();
    }


    /** معرّف الكتاب = اسم ملف PDF المرفوع: uploads/book3117_2026….pdf ← book3117_2026… */
    public static function bookIdentify(FileManager $record): string
    {
        return pathinfo($record->path, PATHINFO_FILENAME);
    }

    /** عنوان مبدئي من اسم الملف الأصلي: "2017-klelah_dimnah.pdf" ← "2017 klelah dimnah" */
    public static function titleFromFileName(?string $name): string
    {
        $title = preg_replace('/\.(pdf|txt|docx|epub)$/i', '', (string) $name);
        $title = preg_replace('/\s*\(.*?\)\s*/u', ' ', $title);      // "(arab-books.com)" و "(1)"
        $title = preg_replace('/[_\-]+/u', ' ', $title);
        $title = preg_replace('/\bPDF\b/i', '', $title);

        return trim(preg_replace('/\s+/u', ' ', $title));
    }
} 