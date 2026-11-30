<?php

namespace App\Filament\Resources\BookResource\RelationManagers;

use App\Services\BookSiteService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * بيانات الكتاب بكل لغة (العنوان، المؤلف، الملخص) في صفحة تعديل الكتاب.
 * تصحيح ما يستخرجه الذكاء الاصطناعي، أو إضافة لغة يدويًا.
 */
class BookInfosRelationManager extends RelationManager
{
    protected static string $relationship = 'bookInfos';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Book details by language');
    }

    public static function getModelLabel(): string
    {
        return __('Book details');
    }

    /** اسم اللغة كما يُخزَّن (English) ← اسمها بلغتها (English / العربية / Русский) */
    private static function languages(): array
    {
        return app(BookSiteService::class)->knownLanguages();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('language')
                ->label(__('Language'))
                ->options(self::languages())
                ->searchable()
                ->required()
                // لغة واحدة لكل كتاب
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('book_id', $this->getOwnerRecord()->id)),
            Forms\Components\TextInput::make('title')
                ->label(__('Book title'))
                ->required()
                ->maxLength(500),
            Forms\Components\Textarea::make('subtitle')
                ->label(__('Subtitle'))
                ->helperText(__('Descriptive text shown under the title in a smaller font, on the book page and the cover.'))
                ->rows(2)
                ->maxLength(500),
            Forms\Components\TextInput::make('author')
                ->label(__('Author'))
                ->required()
                ->maxLength(500),
            Forms\Components\Textarea::make('book_summary')
                ->label(__('Book summary'))
                ->rows(6)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $own = app(BookSiteService::class)->normalizeLanguage($this->getOwnerRecord()->book_language);

        return $table
            ->recordTitleAttribute('title')
            ->columns([
                Tables\Columns\TextColumn::make('language')
                    ->label(__('Language'))
                    ->formatStateUsing(fn ($state) => self::languages()[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => $state === $own ? 'primary' : 'gray')
                    ->description(fn ($record) => $record->language === $own ? __('Original language') : null),
                Tables\Columns\TextColumn::make('title')->label(__('Book title'))->wrap()
                    ->description(fn ($record) => $record->subtitle),
                Tables\Columns\TextColumn::make('author')->label(__('Author'))->wrap(),
                Tables\Columns\TextColumn::make('book_summary')->label(__('Book summary'))->limit(80)->wrap()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('updated_at')->label(__('Updated'))->since()->toggleable(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label(__('Add language')),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading(__('No book details yet'))
            ->paginated(false);
    }
}
