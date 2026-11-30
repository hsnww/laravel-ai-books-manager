<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NewsletterSubscriberResource\Pages;
use App\Http\Controllers\NewsletterController;
use App\Jobs\SyncNewsletterSubscriberJob;
use App\Models\NewsletterSubscriber;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** مشتركو النشرة: الحالة واللغة والمزامنة مع Brevo (الحملات نفسها تُدار من Brevo) */
class NewsletterSubscriberResource extends Resource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static ?string $navigationIcon = 'heroicon-o-envelope-open';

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
        return __('Newsletter subscribers');
    }

    public static function getModelLabel(): string
    {
        return __('Subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Newsletter subscribers');
    }

    public static function statusLabels(): array
    {
        return ['pending' => __('Awaiting confirmation'), 'confirmed' => __('Confirmed'), 'unsubscribed' => __('Unsubscribed')];
    }

    public static function table(Table $table): Table
    {
        $languages = NewsletterController::languages();

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('email')->label(__('Email'))->searchable()->copyable(),
                Tables\Columns\TextColumn::make('language')->label(__('Language'))->badge()
                    ->formatStateUsing(fn ($state) => $languages[$state] ?? $state),
                Tables\Columns\TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => self::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'confirmed' => 'success', 'pending' => 'warning', default => 'gray' }),
                Tables\Columns\IconColumn::make('synced')->label('Brevo')
                    ->state(fn (NewsletterSubscriber $r) => $r->synced_at !== null)
                    ->boolean()
                    ->tooltip(fn (NewsletterSubscriber $r) => $r->sync_error ?: $r->synced_at?->format('Y-m-d H:i')),
                Tables\Columns\TextColumn::make('source')->label(__('Source'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label(__('Date'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label(__('Status'))->options(self::statusLabels()),
                Tables\Filters\SelectFilter::make('language')->label(__('Language'))->options($languages),
            ])
            ->actions([
                Tables\Actions\Action::make('sync')
                    ->label(__('Send to Brevo'))
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (NewsletterSubscriber $r) => $r->status === 'confirmed')
                    ->action(function (NewsletterSubscriber $r) {
                        SyncNewsletterSubscriberJob::dispatch($r->id);
                        Notification::make()->title(__('Queued for Brevo.'))->success()->send();
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('sync_selected')
                    ->label(__('Send to Brevo'))
                    ->icon('heroicon-o-arrow-path')
                    ->action(function (Collection $records) {
                        $records->where('status', 'confirmed')->each(fn ($r) => SyncNewsletterSubscriberJob::dispatch($r->id));
                        Notification::make()->title(__('Queued for Brevo.'))->success()->send();
                    }),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListNewsletterSubscribers::route('/')];
    }
}
