<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactMessageResource\Pages;
use App\Models\ContactMessage;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** رسائل "تواصل معنا": قراءة، ورد بالبريد، وأرشفة */
class ContactMessageResource extends Resource
{
    protected static ?string $model = ContactMessage::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox';

    protected static ?int $navigationSort = 3;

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
        return __('Messages');
    }

    public static function getModelLabel(): string
    {
        return __('Message');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Messages');
    }

    /** عدد الرسائل غير المقروءة بجانب اسم القسم */
    public static function getNavigationBadge(): ?string
    {
        $count = ContactMessage::where('status', 'new')->count();

        return $count ? (string) $count : null;
    }

    public static function statusLabels(): array
    {
        return ['new' => __('New'), 'read' => __('Read'), 'archived' => __('Archived')];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label(__('Name'))->searchable()
                    ->weight(fn (ContactMessage $r) => $r->status === 'new' ? 'bold' : null)
                    ->description(fn (ContactMessage $r) => $r->email),
                Tables\Columns\TextColumn::make('subject')->label(__('Subject'))->placeholder('—')->searchable()
                    ->description(fn (ContactMessage $r) => \Illuminate\Support\Str::limit($r->message, 90))
                    ->wrap(),
                Tables\Columns\TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => self::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'new' => 'warning', 'archived' => 'gray', default => 'success' }),
                Tables\Columns\TextColumn::make('created_at')->label(__('Date'))->since()->sortable()
                    ->tooltip(fn (ContactMessage $r) => $r->created_at?->format('Y-m-d H:i')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label(__('Status'))->options(self::statusLabels()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->after(fn (ContactMessage $record) => $record->status === 'new'
                        ? $record->update(['status' => 'read', 'read_at' => now()]) : null),
                Tables\Actions\Action::make('reply')
                    ->label(__('Reply'))
                    ->icon('heroicon-o-envelope')
                    ->url(fn (ContactMessage $r) => 'mailto:' . $r->email . '?subject=' . rawurlencode('Re: ' . ($r->subject ?: \App\Support\Site::name())), shouldOpenInNewTab: true),
                Tables\Actions\Action::make('archive')
                    ->label(__('Archive'))
                    ->icon('heroicon-o-archive-box')
                    ->color('gray')
                    ->visible(fn (ContactMessage $r) => $r->status !== 'archived')
                    ->action(fn (ContactMessage $r) => $r->update(['status' => 'archived', 'read_at' => $r->read_at ?? now()])),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('mark_read')
                    ->label(__('Mark as read'))
                    ->icon('heroicon-o-check')
                    ->action(fn (Collection $records) => $records->each->update(['status' => 'read', 'read_at' => now()])),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(2)->schema([
                Infolists\Components\TextEntry::make('name')->label(__('Name')),
                Infolists\Components\TextEntry::make('email')->label(__('Email'))->copyable(),
                Infolists\Components\TextEntry::make('subject')->label(__('Subject'))->placeholder('—')->columnSpanFull(),
                Infolists\Components\TextEntry::make('message')->label(__('Message'))->columnSpanFull()
                    ->extraAttributes(['style' => 'white-space: pre-line']),
                Infolists\Components\TextEntry::make('created_at')->label(__('Date'))->dateTime('Y-m-d H:i'),
                Infolists\Components\TextEntry::make('locale')->label(__('Interface language'))->placeholder('—'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContactMessages::route('/')];
    }
}
