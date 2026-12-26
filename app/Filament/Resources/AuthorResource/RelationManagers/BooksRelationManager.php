<?php

namespace App\Filament\Resources\AuthorResource\RelationManagers;

use App\Models\Book;
use App\Support\AdminBookInfo;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** كتب المؤلف: ربط كتاب بدور (مؤلف أو مترجم)، وفك الربط */
class BooksRelationManager extends RelationManager
{
    protected static string $relationship = 'books';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Books');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (Book $record) => AdminBookInfo::display($record)?->title ?? $record->book_identify)
            ->modifyQueryUsing(fn ($query) => $query->with('bookInfos'))
            ->columns([
                Tables\Columns\TextColumn::make('title')->label(__('Title'))
                    ->getStateUsing(fn (Book $record) => AdminBookInfo::display($record)?->title ?? $record->book_identify),
                Tables\Columns\TextColumn::make('role')->label(__('Role'))->badge()
                    ->getStateUsing(fn (Book $record) => $record->pivot->role)
                    ->formatStateUsing(fn ($state) => $state === 'translator' ? __('Translator') : __('Author')),
                Tables\Columns\IconColumn::make('is_published')->label(__('Visible to visitors'))->boolean(),
            ])
            ->headerActions([
                Tables\Actions\AttachAction::make()
                    ->label(__('Link a book'))
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['book_identify', 'slug'])
                    ->recordSelectOptionsQuery(fn ($query) => $query->with('bookInfos'))
                    ->form(fn (Tables\Actions\AttachAction $action) => [
                        $action->getRecordSelect()->getOptionLabelFromRecordUsing(fn (Book $b) => AdminBookInfo::display($b)?->title ?? $b->book_identify),
                        Forms\Components\Select::make('role')->label(__('Role'))
                            ->options(['author' => __('Author'), 'translator' => __('Translator')])->default('author')->required(),
                    ])
                    ->after(fn () => \App\Support\PageCache::bumpListing()),
            ])
            ->actions([
                Tables\Actions\Action::make('edit_book')->label(__('Book'))->icon('heroicon-o-pencil-square')->color('gray')
                    ->url(fn (Book $record) => \App\Filament\Resources\BookResource::getUrl('edit', ['record' => $record])),
                Tables\Actions\DetachAction::make()->label(__('Unlink'))
                    ->using(function (Book $record) {
                        \Illuminate\Support\Facades\DB::table('book_author')->where('author_id', $this->getOwnerRecord()->id)
                            ->where('book_id', $record->id)->where('role', $record->pivot->role)->delete();
                        \App\Support\PageCache::bumpBook($record->id);
                        \App\Support\PageCache::bumpListing();
                    }),
            ]);
    }
}
