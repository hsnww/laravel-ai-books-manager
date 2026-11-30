<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CommentResource\Pages;
use App\Models\Comment;
use App\Services\BookSiteService;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** مراجعة تعليقات القراء: قبول، أو إخفاء، أو حذف */
class CommentResource extends Resource
{
    protected static ?string $model = Comment::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 5;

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
        return __('Comments');
    }

    public static function getModelLabel(): string
    {
        return __('Comment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Comments');
    }

    /** عدد التعليقات بانتظار المراجعة */
    public static function getNavigationBadge(): ?string
    {
        $count = Comment::where('status', 'pending')->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function statusLabels(): array
    {
        return ['pending' => __('Awaiting review'), 'approved' => __('Published'), 'rejected' => __('Hidden')];
    }

    public static function table(Table $table): Table
    {
        $site = app(BookSiteService::class);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user:id,name,email', 'book.bookInfos']))
            ->columns([
                Tables\Columns\TextColumn::make('body')->label(__('Comment'))->wrap()->limit(200)
                    ->description(fn (Comment $c) => ($c->user->name ?? '—') . ' · ' . ($c->user->email ?? '')),
                Tables\Columns\TextColumn::make('book_id')->label(__('Book'))
                    ->formatStateUsing(fn (Comment $c) => $site->info($c->book, $c->language)?->title ?: $c->book?->book_identify)
                    ->url(fn (Comment $c) => $c->book ? $site->url($c->book, $c->language, 'book') . '#comments' : null, true)
                    ->description(fn (Comment $c) => $site->nativeName($c->language)),
                Tables\Columns\TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => self::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'approved' => 'success', 'pending' => 'warning', default => 'gray' }),
                Tables\Columns\TextColumn::make('created_at')->label(__('Date'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label(__('Status'))->options(self::statusLabels())->default('pending'),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->label(__('Publish'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Comment $c) => $c->status !== 'approved')
                    ->action(fn (Comment $c) => $c->update(['status' => 'approved', 'approved_at' => now()])),
                Tables\Actions\Action::make('hide')->label(__('Hide'))->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (Comment $c) => $c->status !== 'rejected')
                    ->action(fn (Comment $c) => $c->update(['status' => 'rejected'])),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('approve_selected')->label(__('Publish'))->icon('heroicon-o-check')
                    ->action(fn (Collection $records) => $records->each->update(['status' => 'approved', 'approved_at' => now()])),
                Tables\Actions\BulkAction::make('hide_selected')->label(__('Hide'))->icon('heroicon-o-eye-slash')
                    ->action(fn (Collection $records) => $records->each->update(['status' => 'rejected'])),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListComments::route('/')];
    }
}
