<?php

namespace App\Support;

use App\Models\Book;
use Closure;
use Filament\Forms;
use Filament\Forms\Get;

/**
 * حقول حقوق النشر في لوحة الإدارة (نافذة رفع الكتاب وصفحة تعديل الكتاب).
 * "ملك عام" لا يُقبل إلا بعد انقضاء مدة الحماية: 50 سنة للعربي و70 لغيره من وفاة آخر صاحب حق.
 */
class RightsForm
{
    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            'protected' => __('Protected: publish summaries, key points and articles only'),
            'public_domain' => __('Public domain: publish the full text'),
            'licensed' => __('Licensed by the rights holder: publish the full text'),
        ];
    }

    /**
     * @param  string  $languageField  اسم حقل لغة الكتاب في النموذج (لحساب مدة الحماية)
     * @return array<int, Forms\Components\Component>
     */
    public static function fields(string $languageField, bool $withDeclaration = false, bool $withHiddenChapters = false): array
    {
        $until = fn (Get $get) => Book::protectedUntilYear((int) $get('rights_death_year') ?: null, $get($languageField));

        return array_values(array_filter([
            Forms\Components\Radio::make('rights_status')
                ->label(__('Publishing rights'))
                ->options(self::statuses())
                ->default('protected')
                ->required()
                ->live()
                ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get, $until) {
                    if ($value !== 'public_domain') {
                        return;
                    }
                    $year = $until($get);
                    if ($year === null) {
                        $fail(__('Enter the death year of the last rights holder to mark the book as public domain.'));
                    } elseif ($year >= (int) date('Y')) {
                        $fail(__('Still protected until the end of :year (50 years for Arabic books, 70 for others).', ['year' => $year]));
                    }
                }]),

            Forms\Components\TextInput::make('rights_death_year')
                ->label(__('Death year of the last rights holder'))
                ->helperText(__('The author, translator or editor of this edition, whoever died last.'))
                ->numeric()
                ->minValue(-3000)
                ->maxValue((int) date('Y'))
                ->live(debounce: 500)
                // المؤلفون والمترجمون المربوطون معروفة وفاتهم كلهم: زر يملأ آخرها (لا يتغير شيء تلقائيًا)
                ->suffixAction(function ($record) {
                    if (! $record instanceof Book) {
                        return null;
                    }
                    $deaths = $record->people()->pluck('death_year');
                    if ($deaths->isEmpty() || $deaths->contains(null)) {
                        return null;
                    }
                    $year = (int) $deaths->max();

                    return Forms\Components\Actions\Action::make('deathFromAuthors')
                        ->icon('heroicon-o-user')
                        ->tooltip(__('Use the death year of the linked authors: :year', ['year' => $year]))
                        ->action(fn (Forms\Set $set) => $set('rights_death_year', $year));
                })
                ->hint(function (Get $get) use ($until) {
                    $year = $until($get);
                    if ($year === null) {
                        return null;
                    }

                    return $year < (int) date('Y')
                        ? __('Protection ended in :year', ['year' => $year])
                        : __('Protected until the end of :year', ['year' => $year]);
                }),

            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('publisher')->label(__('Publisher'))->maxLength(255),
                Forms\Components\TextInput::make('publication_year')->label(__('Publication year'))->numeric()->minValue(-3000)->maxValue((int) date('Y')),
            ]),

            Forms\Components\TextInput::make('purchase_url')
                ->label(__('Purchase link'))
                ->helperText(__('A store or publisher page. Shown as "Buy the book" next to the summaries.'))
                ->url()
                ->maxLength(500),

            Forms\Components\Textarea::make('rights_note')
                ->label(__('Rights note'))
                ->helperText(__('The edition source, or the permission document for licensed books.'))
                ->rows(2)
                ->required(fn (Get $get) => $get('rights_status') === 'licensed'),

            $withHiddenChapters
                ? Forms\Components\TagsInput::make('hidden_chapters')
                    ->label(__('Chapters whose text is never published'))
                    ->helperText(__('Chapter numbers, e.g. a modern editor\'s introduction in a public-domain book. Their summaries stay published.'))
                    ->placeholder(__('Chapter number'))
                    ->nestedRecursiveRules(['integer', 'min:1'])
                    ->dehydrateStateUsing(fn ($state) => array_values(array_map('intval', array_filter((array) $state, 'is_numeric'))) ?: null)
                : null,

            $withDeclaration
                ? Forms\Components\Checkbox::make('rights_declaration')
                    ->label(__('I confirm that the publishing rights above are correct, and I am responsible for this upload.'))
                    ->accepted()
                    ->dehydrated(false)
                : null,
        ]));
    }
}
