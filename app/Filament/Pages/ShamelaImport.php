<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UploadManagerResource;
use App\Services\BookSiteService;
use App\Services\ShamelaImportService;
use App\Support\RightsForm;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use RuntimeException;
use Throwable;

/**
 * استيراد كتاب مُصدَّر من المكتبة الشاملة (HTML): رفع الملفات وتحويلها، ثم مراجعة
 * بيانات الغلاف والفصول، ثم حفظ الكتاب مقسمًا في المكتبة وفتح صفحة مراجعة التقسيم.
 */
class ShamelaImport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-code-bracket-square';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'shamela-import';

    protected static string $view = 'filament.pages.shamela-import';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** ناتج التحويل المحفوظ على الخادم (لا يتغير من المتصفح) */
    #[Locked]
    public ?string $token = null;

    public static function canAccess(): bool
    {
        // النص الكامل يُقرأ هنا: الشرط نفسه لصفحات الملفات
        return Gate::allows('manage-books');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('File Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Import from Shamela');
    }

    public function getTitle(): string
    {
        return __('Import from Shamela');
    }

    public function getSubheading(): ?string
    {
        return __('Turns a book exported from al-Maktaba al-Shamela as HTML into a text book split into chapters by its headings.');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Wizard::make([
                Forms\Components\Wizard\Step::make(__('Files'))
                    ->icon('heroicon-o-cloud-arrow-up')
                    ->schema($this->uploadFields())
                    ->afterValidation(fn () => $this->convert()),
                Forms\Components\Wizard\Step::make(__('Review and save'))
                    ->icon('heroicon-o-check-circle')
                    ->schema($this->reviewFields()),
            ])->submitAction(new HtmlString(\Illuminate\Support\Facades\Blade::render(
                '<x-filament::button type="submit" wire:target="save" icon="heroicon-o-book-open">{{ $label }}</x-filament::button>',
                ['label' => __('Save to the library')]
            ))),
        ]);
    }

    /** @return array<int, Forms\Components\Component> */
    private function uploadFields(): array
    {
        return [
            Forms\Components\FileUpload::make('files')
                ->label(__('Shamela HTML files'))
                ->helperText(__('One book only: its .htm file, all its volume files (001.htm, 002.htm...), or a ZIP of them. Maximum :size MB per file.', ['size' => config('uploads.pdf_max_mb')]))
                ->acceptedFileTypes(['text/html', 'application/zip', 'application/x-zip-compressed'])
                ->multiple()
                ->maxFiles(50)
                ->maxSize(config('uploads.pdf_max_mb') * 1024)
                ->storeFiles(false)
                ->previewable(false)
                ->required(),
            Forms\Components\Radio::make('mode')
                ->label(__('If the book has several volumes'))
                ->options([
                    'single' => __('Merge all volumes into one book'),
                    'series' => __('A separate book for each volume, linked as a series'),
                ])
                ->descriptions(['series' => __('Better for large books: each volume is processed on its own.')])
                ->default('single')
                ->required(),
            Forms\Components\Section::make(__('Conversion options'))
                ->collapsed()
                ->schema([
                    Forms\Components\Toggle::make('merge_empty')
                        ->label(__('Join a heading that has no text with the next heading'))
                        ->helperText(__('Prevents empty chapters, e.g. a "book" heading followed directly by a "chapter" heading.'))
                        ->default(true),
                    Forms\Components\Toggle::make('join_pages')
                        ->label(__('Join sentences cut between two pages'))
                        ->default(true),
                    Forms\Components\Toggle::make('page_marks')
                        ->label(__('Keep the printed page numbers in the text'))
                        ->default(false),
                ]),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    private function reviewFields(): array
    {
        $site = app(BookSiteService::class);

        return [
            Forms\Components\Placeholder::make('summary')
                ->hiddenLabel()
                ->content(fn () => view('filament.pages.partials.shamela-summary', [
                    'result' => app(ShamelaImportService::class)->result($this->token),
                    'maxReview' => ShamelaImportService::MAX_REVIEW_CHAPTERS,
                ])),
            Forms\Components\Section::make(__('Book details'))
                ->description(__('Read from the book cover page. Check them before saving.'))
                ->schema([
                    Forms\Components\TextInput::make('title')->label(__('Book title'))->required()->maxLength(480),
                    Forms\Components\Textarea::make('subtitle')->label(__('Subtitle'))->rows(2)->maxLength(500),
                    Forms\Components\TextInput::make('author')->label(__('Author'))->maxLength(500),
                    Forms\Components\Select::make('language')
                        ->label(__('Book language'))
                        ->options(fn () => collect($site->knownLanguages())->mapWithKeys(fn ($native, $name) => [$site->code($name) => $native])->all())
                        ->default('ar')
                        ->searchable()
                        ->required()
                        ->live(),
                ]),
            Forms\Components\Fieldset::make(__('Publishing rights'))
                ->columns(1)
                ->schema(RightsForm::fields('language', withDeclaration: true)),
        ];
    }

    /** نهاية الخطوة الأولى: تحويل الملفات وتعبئة بيانات الخطوة الثانية */
    private function convert(): void
    {
        $service = app(ShamelaImportService::class);
        $service->discard($this->token); // عاد وغيّر الملفات أو الخيارات
        $this->token = null;

        try {
            $files = collect($this->data['files'] ?? [])
                ->map(fn ($f) => ['path' => $f->getRealPath(), 'name' => $f->getClientOriginalName()])
                ->values()->all();

            $this->token = $service->convert($files, [
                'split_parts' => ($this->data['mode'] ?? 'single') === 'series',
                'merge_empty' => (bool) ($this->data['merge_empty'] ?? true),
                'join_pages' => (bool) ($this->data['join_pages'] ?? true),
                'page_marks' => (bool) ($this->data['page_marks'] ?? false),
            ]);
        } catch (Throwable $e) {
            $this->notifyFailure(__('The files could not be converted'), $e);

            throw new Halt(); // يبقى في خطوة الملفات
        }

        $meta = $service->result($this->token)['meta'];
        $note = collect([
            __('Source: al-Maktaba al-Shamela'),
            $meta['editor'] ? __('Editor or translator') . ': ' . $meta['editor'] : null,
            $meta['author_death_year'] ? __('Author\'s death year') . ': ' . $meta['author_death_year'] : null,
        ])->filter()->implode("\n");

        $this->data = array_merge($this->data, [
            'title' => $meta['title'],
            'subtitle' => null,
            'author' => $meta['author'],
            'publisher' => mb_substr((string) $meta['publisher'], 0, 255) ?: null,
            'publication_year' => $meta['publication_year'] && $meta['publication_year'] <= (int) date('Y') ? $meta['publication_year'] : null,
            // لكتاب محقق أو مترجم صاحب حق آخر لا نعرف وفاته: يكتبها المدير بنفسه
            'rights_death_year' => $meta['editor'] ? null : $meta['author_death_year'],
            'rights_note' => $note,
            'rights_declaration' => false,
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        try {
            if (! $this->token) {
                throw new RuntimeException(__('The converted text is no longer available. Upload the files again.'));
            }
            $books = app(ShamelaImportService::class)->import($this->token, $data, auth()->id());
        } catch (Throwable $e) {
            $this->notifyFailure(__('The book could not be saved'), $e);

            return;
        }
        $this->token = null;

        Notification::make()
            ->title(count($books) > 1
                ? __(':count volumes were saved as a linked series.', ['count' => count($books)])
                : __('The book was saved and split into chapters. Review them, then start processing.'))
            ->success()
            ->send();

        $this->redirect(count($books) > 1
            ? UploadManagerResource::getUrl('index')
            : route('book-import.show', $books[0]->book_identify));
    }

    private function notifyFailure(string $title, Throwable $e): void
    {
        // الأخطاء المتوقعة رسائلها مفهومة؛ وغيرها يُسجل
        if (! $e instanceof RuntimeException || $e instanceof \Illuminate\Database\QueryException) {
            report($e);
        }
        Notification::make()->title($title)->body(mb_substr($e->getMessage(), 0, 500))->danger()->persistent()->send();
    }
}
