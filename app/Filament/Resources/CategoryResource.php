<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryResource\Pages;
use App\Models\Category;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** تصنيفات الكتب: الاسم بالعربية والإنجليزية، والأيقونة، والترتيب في شريط التصفية */
class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string
    {
        return __('Data Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Categories');
    }

    public static function getModelLabel(): string
    {
        return __('Category');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Categories');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('names.ar')->label(__('Name in Arabic'))->required()->maxLength(60),
            Forms\Components\TextInput::make('names.en')->label(__('Name in English'))->required()->maxLength(60),
            Forms\Components\TextInput::make('slug')
                ->label(__('Link name (slug)'))
                ->helperText(__('Latin letters and dashes; appears in the library filter link.'))
                ->required()->maxLength(60)->unique(ignoreRecord: true)
                ->regex('/^[a-z0-9-]+$/'),
            Forms\Components\TextInput::make('icon')
                ->label(__('Icon'))
                ->helperText(__('Font Awesome icon name, e.g. fa-scroll'))
                ->maxLength(40),
            Forms\Components\TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                Tables\Columns\TextColumn::make('names.ar')->label(__('Name in Arabic')),
                Tables\Columns\TextColumn::make('names.en')->label(__('Name in English')),
                Tables\Columns\TextColumn::make('slug')->label(__('Link name (slug)'))->fontFamily('mono')->size('xs'),
                Tables\Columns\TextColumn::make('books_count')->label(__('Books'))->counts('books')->badge(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
