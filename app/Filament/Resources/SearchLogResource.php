<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SearchLogResource\Pages;
use App\Models\SearchLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * سجل البحث (قراءة فقط): رصد الإساءة (المرفوض، والضغط من مصدر واحد) ومعرفة ما يبحث عنه القراء.
 * المصدر HMAC للـ IP: يكفي للتمييز بين المصادر دون تخزين الـ IP نفسه. يُحذف بعد 30 يومًا.
 */
class SearchLogResource extends Resource
{
    protected static ?string $model = SearchLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?int $navigationSort = 4;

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
        return __('Search logs');
    }

    public static function getModelLabel(): string
    {
        return __('Search logs');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Search logs');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('query')->label(__('Query'))->searchable()->wrap(),
                Tables\Columns\TextColumn::make('scope')->label(__('Scope'))->badge()
                    ->description(fn (SearchLog $log) => $log->scope_key),
                Tables\Columns\TextColumn::make('results')->label(__('Results'))->numeric()->sortable(),
                Tables\Columns\TextColumn::make('ms')->label(__('Time (ms)'))->numeric()->sortable(),
                Tables\Columns\IconColumn::make('cached')->label(__('Cached'))->boolean(),
                Tables\Columns\TextColumn::make('rejected')->label(__('Rejected'))->badge()->color('danger')->placeholder('—'),
                Tables\Columns\TextColumn::make('user.name')->label(__('User'))->placeholder(__('Visitor')),
                Tables\Columns\TextColumn::make('ip_hash')->label(__('Source'))
                    ->formatStateUsing(fn (string $state) => substr($state, 0, 10))
                    ->fontFamily('mono')->searchable(),
                Tables\Columns\TextColumn::make('created_at')->label(__('Date'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('rejected')->label(__('Rejected'))
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('rejected'),
                        false: fn (Builder $q) => $q->whereNull('rejected'),
                    ),
                Tables\Filters\Filter::make('no_results')->label(__('No results'))
                    ->query(fn (Builder $q) => $q->whereNull('rejected')->where('results', 0)),
                Tables\Filters\SelectFilter::make('scope')->label(__('Scope'))
                    ->options(['all' => __('All books'), 'category' => __('A category'), 'book' => __('This book')]),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSearchLogs::route('/')];
    }
}
