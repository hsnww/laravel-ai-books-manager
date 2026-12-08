<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BookChatResource\Pages;
use App\Models\BookChat;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * سجل المحادثة مع الكتب (قراءة فقط): لتقييم جودة الأجوبة وتكلفتها قبل فتح الميزة للقراء،
 * ورصد الطلبات الاستغراقية ومحاولات نسخ النص (flag).
 */
class BookChatResource extends Resource
{
    protected static ?string $model = BookChat::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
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
        return __('Book chats');
    }

    public static function getModelLabel(): string
    {
        return __('Book chat');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Book chats');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['book.bookInfos', 'user']))
            ->columns([
                Tables\Columns\TextColumn::make('book.book_identify')->label(__('Book'))
                    ->formatStateUsing(fn ($state, BookChat $chat) => $chat->book?->bookInfos->first()?->title ?: $state)
                    ->searchable()->wrap(),
                Tables\Columns\TextColumn::make('user.name')->label(__('User'))->searchable()->placeholder(__('Visitor')),
                Tables\Columns\TextColumn::make('language')->label(__('Language'))->badge(),
                Tables\Columns\TextColumn::make('messages_count')->label(__('Messages'))->numeric()->sortable(),
                Tables\Columns\TextColumn::make('flagged_count')->label(__('Flagged'))->badge()
                    ->counts(['messages as flagged_count' => fn ($m) => $m->whereNotNull('flag')])
                    ->color(fn ($state) => $state ? 'danger' : 'gray'),
                Tables\Columns\TextColumn::make('general_count')->label(__('General context'))->badge()
                    ->counts(['messages as general_count' => fn ($m) => $m->whereNotNull('general')])
                    ->color(fn ($state) => $state ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('messages_sum_input_tokens')->label(__('Input tokens'))->sum('messages', 'input_tokens')
                    ->numeric()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('messages_sum_output_tokens')->label(__('Output tokens'))->sum('messages', 'output_tokens')
                    ->numeric()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('cost')->label(__('Cost'))->money('USD', 4)->sortable()
                    ->summarize(Sum::make()->label(__('Total'))->money('USD', 4)),
                Tables\Columns\TextColumn::make('updated_at')->label(__('Last message'))->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('book_id')->label(__('Book'))->relationship('book', 'book_identify')->searchable(),
                Tables\Filters\SelectFilter::make('user_id')->label(__('User'))->relationship('user', 'name')->searchable(),
                Tables\Filters\SelectFilter::make('audience')->label(__('Role'))
                    ->options(fn () => ['__guest' => __('Visitors (not signed in)')]
                        + \Spatie\Permission\Models\Role::orderBy('name')->pluck('name', 'name')->map(fn ($n) => \App\Support\PermissionLabels::role($n))->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        '__guest' => $query->whereNull('user_id'),
                        default => $query->whereHas('user', fn ($u) => $u->role($data['value'])),
                    }),
                Tables\Filters\Filter::make('flagged')->label(__('Flagged'))
                    ->query(fn (Builder $query) => $query->whereHas('messages', fn ($m) => $m->whereNotNull('flag'))),
                Tables\Filters\Filter::make('general')->label(__('General context'))
                    ->query(fn (Builder $query) => $query->whereHas('messages', fn ($m) => $m->whereNotNull('general'))),
                Tables\Filters\Filter::make('date')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from')->label(__('From')),
                        \Filament\Forms\Components\DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('updated_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->actions([Tables\Actions\ViewAction::make()])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('book.book_identify')->label(__('Book')),
                Infolists\Components\TextEntry::make('user.name')->label(__('User'))->placeholder(__('Visitor')),
                Infolists\Components\TextEntry::make('language')->label(__('Language')),
                Infolists\Components\TextEntry::make('cost')->label(__('Cost'))->money('USD', 4),
            ]),
            Infolists\Components\RepeatableEntry::make('messages')->label(__('Messages'))->columnSpanFull()->schema([
                Infolists\Components\TextEntry::make('role')->label('')->badge()
                    ->color(fn ($state) => $state === 'user' ? 'info' : 'success'),
                Infolists\Components\TextEntry::make('flag')->label('')->badge()->color('danger')->placeholder(''),
                Infolists\Components\TextEntry::make('content')->label('')->markdown()->columnSpanFull(),
                Infolists\Components\TextEntry::make('general')->label(__('General context, from outside the book'))
                    ->markdown()->columnSpanFull()->color('gray')->visible(fn ($record) => (bool) $record?->general),
                Infolists\Components\TextEntry::make('sources')->label(__('Sources'))
                    ->formatStateUsing(fn ($state) => is_array($state) ? ($state['number'] ?? '') . ' · ' . ($state['title'] ?? '') : (string) $state)
                    ->badge()->placeholder('—'),
                Infolists\Components\TextEntry::make('usage')->label(__('Usage'))
                    ->state(fn ($record) => $record->role === 'assistant' && $record->provider
                        ? "{$record->provider} · {$record->input_tokens} / {$record->output_tokens} · $" . number_format($record->cost, 5)
                        : null)
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('created_at')->label('')->dateTime(),
            ])->columns(3),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBookChats::route('/'),
            'view' => Pages\ViewBookChat::route('/{record}'),
        ];
    }
}
