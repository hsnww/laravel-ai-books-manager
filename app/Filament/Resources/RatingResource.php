<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RatingResource\Pages;
use App\Models\Rating;
use App\Services\BookSiteService;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** التقييمات بالنجوم: متابعتها وحذف المسيء منها (المتوسطات تظهر للقراء في الصفحات) */
class RatingResource extends Resource
{
    protected static ?string $model = Rating::class;

    protected static ?string $navigationIcon = 'heroicon-o-star';

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole(['super_admin', 'admin']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('System Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Ratings');
    }

    public static function getModelLabel(): string
    {
        return __('Rating');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ratings');
    }

    public static function kindLabels(): array
    {
        return ['book' => __('Book'), 'text' => __('Chapter text'), 'summary' => __('Summary'), 'key_points' => __('Key points')];
    }

    public static function table(Table $table): Table
    {
        $site = app(BookSiteService::class);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('book.bookInfos'))
            ->columns([
                Tables\Columns\TextColumn::make('book_id')->label(__('Book'))
                    ->formatStateUsing(fn (Rating $r) => $site->info($r->book, $r->language ?: 'Arabic')?->title ?: $r->book?->book_identify)
                    ->wrap(),
                Tables\Columns\TextColumn::make('kind')->label(__('Type'))->badge()
                    ->formatStateUsing(fn ($state) => self::kindLabels()[$state] ?? $state),
                Tables\Columns\TextColumn::make('language')->label(__('Language'))
                    ->formatStateUsing(fn ($state) => $state ? $site->nativeName($state) : '—')->placeholder('—'),
                Tables\Columns\TextColumn::make('chapter')->label(__('Chapter'))
                    ->formatStateUsing(fn ($state) => $state ?: '—'),
                Tables\Columns\TextColumn::make('stars')->label(__('Stars'))
                    ->formatStateUsing(fn ($state) => str_repeat('★', (int) $state) . str_repeat('☆', 5 - (int) $state))
                    ->color('warning')->sortable(),
                Tables\Columns\IconColumn::make('user_id')->label(__('Registered reader'))->boolean()
                    ->state(fn (Rating $r) => $r->user_id !== null),
                Tables\Columns\TextColumn::make('updated_at')->label(__('Date'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kind')->label(__('Type'))->options(self::kindLabels()),
                Tables\Filters\SelectFilter::make('language')->label(__('Language'))->options($site->knownLanguages()),
                Tables\Filters\SelectFilter::make('stars')->label(__('Stars'))->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']),
            ])
            ->actions([Tables\Actions\DeleteAction::make()])
            ->bulkActions([Tables\Actions\DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRatings::route('/')];
    }
}
