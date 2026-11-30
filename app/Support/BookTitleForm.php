<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookCover;
use App\Models\BookInfo;
use App\Services\BookSiteService;
use App\Services\Covers\CoverService;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;

/**
 * نموذج تعديل عنوان الكتاب وعنوانه الفرعي ومؤلفه بلغة معينة (لوحة الإدارة).
 * الحفظ ينعكس على صفحة الكتاب والبطاقات ومحركات البحث، ويعيد رسم الغلاف بالبيانات الجديدة إن طُلب.
 */
class BookTitleForm
{
    /** @return array<int, \Filament\Forms\Components\Component> */
    public static function fields(Book $book): array
    {
        $site = app(BookSiteService::class);

        $detected = app(\App\Services\LanguageDetector::class)->detectBook($book->book_identify);

        return [
            // لغة الكتاب الأصلية (لغة نصه)، مع اللغة المكتشفة من النص للمقارنة
            Forms\Components\Select::make('book_language')
                ->label(__('Original language of the book'))
                ->options(fn () => collect($site->knownLanguages())->mapWithKeys(fn ($native, $name) => [$site->code($name) => $native])->all())
                ->searchable()
                ->required()
                ->helperText($detected
                    ? __('Detected from the text: :lang', ['lang' => $site->nativeName($detected)])
                    : __('The language could not be detected from the text.')),
            Forms\Components\Select::make('language')
                ->label(__('Language of these details'))
                ->options(self::languageOptions($book))
                ->required()
                ->live()
                // تغيير اللغة يملأ الحقول ببيانات تلك اللغة
                ->afterStateUpdated(function (Set $set, ?string $state) use ($book) {
                    foreach (self::values($book, $state) as $key => $value) {
                        $set($key, $value);
                    }
                }),
            Forms\Components\TextInput::make('title')
                ->label(__('Book title'))
                ->required()
                ->maxLength(500)
                ->helperText(__('A long title can be split: the part after the colon becomes the subtitle.'))
                ->suffixAction(
                    Forms\Components\Actions\Action::make('split')
                        ->icon('heroicon-m-scissors')
                        ->tooltip(__('Split at the colon'))
                        ->action(function (Get $get, Set $set) {
                            [$title, $subtitle] = BookInfo::splitTitle((string) $get('title'));
                            if ($subtitle !== '') {
                                $set('title', $title);
                                $set('subtitle', trim(($get('subtitle') ? $get('subtitle') . ' ' : '') . $subtitle));
                            }
                        })
                ),
            Forms\Components\Textarea::make('subtitle')
                ->label(__('Subtitle'))
                ->helperText(__('Descriptive text shown under the title in a smaller font, on the book page and the cover.'))
                ->rows(2)
                ->maxLength(500),
            Forms\Components\TextInput::make('author')
                ->label(__('Author'))
                ->maxLength(500),
            // التصنيفات (للتصفية في المكتبة)؛ كتاب واحد قد يكون في أكثر من تصنيف
            Forms\Components\CheckboxList::make('categories')
                ->label(__('Categories'))
                ->options(fn () => \App\Models\Category::ordered()->get()->mapWithKeys(fn ($c) => [$c->id => $c->name()])->all())
                ->columns(3)
                ->gridDirection('row'),
            // إظهار الكتاب للزوار أو إخفاؤه (مكرر، قيد المراجعة، بلا ترخيص...)
            Forms\Components\Toggle::make('is_published')
                ->label(__('Visible to visitors'))
                ->helperText(__('Hidden books do not appear in the library, the home page or the sitemap, and their pages are not found for visitors. Managers still see them.')),
            Forms\Components\Toggle::make('update_cover')
                ->label(__('Update the cover of this language with the new texts (free, keeps its design)'))
                ->visible(fn (Get $get) => BookCover::where('book_id', $book->id)->where('language', $get('language'))->exists())
                ->default(true),
        ];
    }

    /** القيم الابتدائية: لغة الكتاب الأصلية */
    public static function fill(Book $book): array
    {
        $site = app(BookSiteService::class);
        $language = $site->normalizeLanguage($book->book_language) ?? 'Arabic';

        return [
            'book_language' => $site->code($language),
            'language' => $language,
            'is_published' => (bool) $book->is_published,
            'categories' => $book->categories()->pluck('categories.id')->all(),
            'update_cover' => true,
        ] + self::values($book, $language);
    }

    /** يحفظ بيانات اللغة ويعيد رسم غلافها إن طُلب؛ يعيد رسالة النتيجة */
    public static function save(Book $book, array $data): string
    {
        if (! empty($data['book_language'])) {
            $book->book_language = $data['book_language'];
        }
        if (array_key_exists('is_published', $data)) {
            $book->is_published = (bool) $data['is_published'];
        }
        if ($book->isDirty()) {
            $book->save();
        }
        if (array_key_exists('categories', $data)) {
            $book->categories()->sync(array_map('intval', (array) $data['categories']));
        }

        $language = $data['language'];
        $info = BookInfo::firstOrNew(['book_id' => $book->id, 'language' => $language]);
        $info->title = trim((string) $data['title']);
        $info->subtitle = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $info->author = trim((string) ($data['author'] ?? ''));
        $info->save();

        $cover = BookCover::where('book_id', $book->id)->where('language', $language)->first();
        if ($cover && ($data['update_cover'] ?? false)) {
            app(CoverService::class)->rerender($cover, [
                'title' => $info->title,
                'subtitle' => (string) $info->subtitle,
                'author' => $info->author,
            ]);

            return __('Book details saved and the cover was updated.');
        }

        return __('Book details saved.');
    }

    private static function values(Book $book, ?string $language): array
    {
        $info = $book->bookInfos()->where('language', $language)->first();

        return [
            'title' => $info?->title,
            'subtitle' => $info?->subtitle,
            'author' => $info?->author,
        ];
    }

    /** لغات الكتاب الحالية أولًا (مع علامة)، ثم بقية اللغات لإضافة ترجمة */
    private static function languageOptions(Book $book): array
    {
        $known = app(BookSiteService::class)->knownLanguages();
        $existing = $book->bookInfos()->pluck('language')->all();

        $options = [];
        foreach ($existing as $lang) {
            $options[$lang] = ($known[$lang] ?? $lang) . ' ✓';
        }

        return $options + array_diff_key($known, $options);
    }
}
