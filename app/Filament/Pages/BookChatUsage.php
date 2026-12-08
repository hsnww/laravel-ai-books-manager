<?php

namespace App\Filament\Pages;

use App\Models\BookChat;
use App\Models\BookChatMessage;
use App\Models\PointTransaction;
use App\Models\User;
use App\Services\PointWallet;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * استهلاك المحادثة مع الكتاب: لكل عضو أسئلته وتكلفتها الفعلية ونقاطه ورصيده، وللزوار مجملًا،
 * مع شحن المحفظة وتعديلها وسجل حركاتها. لتقرير استمرار المحادثة لكل دور أو إغلاقها.
 */
class BookChatUsage extends Page implements HasTable
{
    use InteractsWithTable;

    public const PERIODS = ['today', '7', '30', 'all'];

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.book-chat-usage';

    public string $period = '30';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('System Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Chat usage');
    }

    public function getTitle(): string
    {
        return __('Chat usage');
    }

    public function updatedPeriod(): void
    {
        if (! in_array($this->period, self::PERIODS, true)) {
            $this->period = '30';
        }
        $this->resetTable();
    }

    private function since(): ?\Carbon\Carbon
    {
        return match ($this->period) {
            'today' => now()->startOfDay(),
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            default => null,
        };
    }

    /** يقيّد رسائل المحادثة بالفترة المختارة */
    private function inPeriod(Builder $query, string $column = 'book_chat_messages.created_at'): Builder
    {
        return $query->when($this->since(), fn ($q, $since) => $q->where($column, '>=', $since));
    }

    /** بطاقات أعلى الصفحة */
    public function stats(): array
    {
        $messages = fn () => $this->inPeriod(BookChatMessage::query());
        $answers = $messages()->where('role', 'assistant')->whereNotNull('provider');
        $answered = (clone $answers)->count();
        $guests = $messages()->whereIn('book_chat_id', BookChat::whereNull('user_id')->select('id'));

        return [
            'today' => (float) BookChatMessage::where('created_at', '>=', now()->startOfDay())->sum('cost'),
            'budget' => (float) config('services.book_chat.daily_budget'),
            'cost' => (float) $messages()->sum('cost'),
            'questions' => $messages()->where('role', 'user')->count(),
            'average' => $answered ? (float) (clone $answers)->sum('cost') / $answered : 0.0,
            'points' => (int) $messages()->sum('points'),
            'guest_questions' => (clone $guests)->where('role', 'user')->count(),
            'guest_cost' => (float) (clone $guests)->sum('cost'),
            'paid' => (float) $this->inPeriod(PointTransaction::query(), 'created_at')->sum('paid_usd'),
            'users' => (int) $this->inPeriod(BookChat::query()->whereNotNull('user_id'), 'updated_at')->distinct()->count('user_id'),
        ];
    }

    public function table(Table $table): Table
    {
        $scope = fn (Builder $q) => $this->inPeriod($q);

        return $table
            ->query(fn () => User::query()
                ->where(fn ($q) => $q->whereHas('chatMessages')->orWhereHas('pointTransactions'))
                ->with('roles')
                ->withCount(['chatMessages as questions_count' => fn ($q) => $scope($q)->where('book_chat_messages.role', 'user')])
                ->withCount(['chatMessages as flagged_count' => fn ($q) => $scope($q)->whereNotNull('book_chat_messages.flag')
                    ->where('book_chat_messages.flag', '!=', 'error')->where('book_chat_messages.role', 'assistant')])
                ->withSum(['chatMessages as cost_sum' => $scope], 'cost')
                ->withSum(['chatMessages as points_sum' => $scope], 'points')
                ->withMax('chatMessages as last_at', 'created_at'))
            ->defaultSort('cost_sum', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label(__('Name'))->searchable(['name', 'email'])
                    ->description(fn (User $u) => $u->email),
                Tables\Columns\TextColumn::make('roles.name')->label(__('Roles'))->badge()->placeholder('—')
                    ->formatStateUsing(fn (string $state) => \App\Support\PermissionLabels::role($state)),
                Tables\Columns\TextColumn::make('questions_count')->label(__('Questions'))->numeric()->sortable(),
                Tables\Columns\TextColumn::make('cost_sum')->label(__('Actual cost'))->money('USD', 4)->sortable()->placeholder('$0'),
                Tables\Columns\TextColumn::make('points_sum')->label(__('Points charged'))->numeric()->sortable()->placeholder('0'),
                Tables\Columns\TextColumn::make('points_balance')->label(__('Balance'))->numeric()->sortable()->badge()
                    ->color(fn ($state) => $state > 0 ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('flagged_count')->label(__('Blocked'))->badge()->sortable()
                    ->color(fn ($state) => $state ? 'danger' : 'gray'),
                Tables\Columns\IconColumn::make('email_verified_at')->label(__('Verified'))->boolean()
                    ->state(fn (User $u) => $u->hasVerifiedEmail()),
                Tables\Columns\TextColumn::make('last_at')->label(__('Last question'))->since()->sortable()->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')->label(__('Role'))->relationship('roles', 'name')->multiple()->preload()
                    ->getOptionLabelFromRecordUsing(fn ($record) => \App\Support\PermissionLabels::role($record->name)),
            ])
            ->actions(self::walletActions());
    }

    /** شحن المحفظة وتعديلها وسجلها (هنا وفي صفحة المستخدمين) */
    public static function walletActions(): array
    {
        return [
            Tables\Actions\Action::make('topUp')->label(__('Top up'))->icon('heroicon-o-plus-circle')->color('success')
                ->visible(fn () => auth()->user()?->hasRole('super_admin'))
                ->form([
                    Forms\Components\TextInput::make('points')->label(__('Points'))->integer()->minValue(1)->required()
                        ->helperText(__('1000 points = $1.')),
                    Forms\Components\TextInput::make('paid')->label(__('Amount paid ($)'))->numeric()->minValue(0),
                    Forms\Components\TextInput::make('note')->label(__('Note'))->maxLength(255),
                ])
                ->action(function (User $record, array $data) {
                    $t = PointWallet::credit($record, (int) $data['points'], 'topup', isset($data['paid']) && $data['paid'] !== '' ? (float) $data['paid'] : null, $data['note'] ?? null, auth()->user());
                    Notification::make()->title(__('Balance: :n points', ['n' => $t->balance_after]))->success()->send();
                }),
            Tables\Actions\Action::make('adjust')->label(__('Adjust'))->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->visible(fn () => auth()->user()?->hasRole('super_admin'))
                ->form([
                    Forms\Components\TextInput::make('points')->label(__('Points (+ or −)'))->integer()->required()->notIn([0]),
                    Forms\Components\TextInput::make('note')->label(__('Reason'))->required()->maxLength(255),
                ])
                ->action(function (User $record, array $data) {
                    $t = PointWallet::credit($record, (int) $data['points'], 'adjust', null, $data['note'], auth()->user());
                    Notification::make()->title(__('Balance: :n points', ['n' => $t->balance_after]))->success()->send();
                }),
            Tables\Actions\Action::make('history')->label(__('Wallet history'))->icon('heroicon-o-list-bullet')->color('gray')
                ->visible(fn () => auth()->user()?->hasRole('super_admin'))
                ->modalHeading(fn (User $record) => __('Wallet history') . ' · ' . $record->name)
                ->modalContent(fn (User $record) => view('filament.pages.partials.wallet-history', [
                    'transactions' => $record->pointTransactions()->with('admin')->limit(100)->get(),
                    'balance' => (int) $record->points_balance,
                ]))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Close')),
        ];
    }
}
