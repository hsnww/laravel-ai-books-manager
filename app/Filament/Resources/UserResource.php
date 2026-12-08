<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Support\PermissionLabels;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * المستخدمون وأدوارهم وصلاحياتهم المباشرة. للمدير العام (super_admin) وحده:
 * منح الأدوار يمنح صلاحيات الرفع والإنفاق من رصيد الذكاء الاصطناعي.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    public static function getNavigationGroup(): string
    {
        return __('Users and permissions');
    }

    public static function getNavigationLabel(): string
    {
        return __('Users');
    }

    public static function getModelLabel(): string
    {
        return __('User');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Users');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make(__('Account'))
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                    Forms\Components\TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(255)
                        ->unique(ignoreRecord: true),
                    Forms\Components\TextInput::make('password')
                        ->label(__('Password'))
                        ->password()
                        ->revealable()
                        ->minLength(8)
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                        ->helperText(fn (string $operation) => $operation === 'edit' ? __('Leave empty to keep the current password.') : null),
                    Forms\Components\Toggle::make('verified')
                        ->label(__('Email verified'))
                        ->helperText(__('Unverified accounts cannot open the dashboard.'))
                        ->default(true)
                        ->dehydrated(false)
                        ->afterStateHydrated(fn (Forms\Components\Toggle $component, ?User $record) => $component->state($record ? $record->email_verified_at !== null : true)),
                ]),

            Forms\Components\Section::make(__('Roles and permissions'))
                ->description(__('Uploading books and using their tools is allowed for Super admin and Admin, or for anyone given the "Upload books" permission below.'))
                ->schema([
                    Forms\Components\CheckboxList::make('roles')
                        ->label(__('Roles'))
                        ->relationship('roles', 'name')
                        ->getOptionLabelFromRecordUsing(fn (Role $record) => PermissionLabels::role($record->name))
                        ->columns(2)
                        ->rules([self::keepSuperAdminRule()]),
                    Forms\Components\CheckboxList::make('permissions')
                        ->label(__('Direct permissions (in addition to the roles)'))
                        ->relationship('permissions', 'name')
                        ->getOptionLabelFromRecordUsing(fn ($record) => PermissionLabels::permission($record->name))
                        ->columns(2)
                        ->searchable()
                        ->bulkToggleable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->label(__('Email'))->searchable()->copyable(),
                Tables\Columns\TextColumn::make('roles.name')
                    ->label(__('Roles'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => PermissionLabels::role($state))
                    ->color(fn (string $state) => match ($state) {
                        'super_admin' => 'danger', 'admin' => 'warning', 'moderator' => 'info', default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('can_manage_books')
                    ->label(__('Uploads books'))
                    ->state(fn (User $record) => $record->canManageBooks())
                    ->boolean(),
                Tables\Columns\IconColumn::make('email_verified_at')->label(__('Verified'))->boolean(),
                Tables\Columns\TextColumn::make('points_balance')->label(__('Points'))->numeric()->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label(__('Registered'))->date()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')
                    ->label(__('Role'))
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record) => PermissionLabels::role($record->name)),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make(\App\Filament\Pages\BookChatUsage::walletActions())
                    ->label(__('Points wallet'))->icon('heroicon-o-wallet')->color('gray')
                    ->visible(fn () => auth()->user()?->hasRole('super_admin')),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    // لا يحذف المدير نفسه، ولا آخر مدير عام
                    ->hidden(fn (User $record) => $record->is(auth()->user()) || self::isLastSuperAdmin($record)),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make()
                    ->visible(fn () => auth()->user()?->hasRole('super_admin'))
                    // لا يحذف المدير نفسه ولا أي مدير عام بالحذف المتعدد (يُحذف المدير العام منفردًا بعد نقل الدور)
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                        [$skipped, $deletable] = $records->partition(fn (User $u) => $u->is(auth()->user()) || $u->hasRole('super_admin'));
                        $deletable->each->delete();
                        \Filament\Notifications\Notification::make()
                            ->title(__(':n members deleted.', ['n' => $deletable->count()]))
                            ->body($skipped->isNotEmpty() ? __('Skipped (yourself or a super admin): :names', ['names' => $skipped->pluck('name')->implode('، ')]) : null)
                            ->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    /** لا يُزال دور المدير العام من الحساب الحالي ولا من آخر مدير عام (منع إغلاق الإدارة على الجميع) */
    private static function keepSuperAdminRule(): Closure
    {
        return function (?User $record) {
            return function (string $attribute, $value, Closure $fail) use ($record) {
                if (! $record || ! $record->hasRole('super_admin')) {
                    return;
                }

                $superId = (string) Role::where('name', 'super_admin')->value('id');
                if (in_array($superId, array_map('strval', (array) $value), true)) {
                    return;
                }

                if ($record->is(auth()->user())) {
                    $fail(__('You cannot remove the Super admin role from your own account.'));
                } elseif (self::isLastSuperAdmin($record)) {
                    $fail(__('This is the last Super admin; give the role to another account first.'));
                }
            };
        };
    }

    public static function isLastSuperAdmin(User $user): bool
    {
        return $user->hasRole('super_admin') && User::role('super_admin')->count() === 1;
    }
}
