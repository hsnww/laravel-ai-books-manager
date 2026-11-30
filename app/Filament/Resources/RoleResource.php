<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Support\PermissionLabels;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;

/** الأدوار وصلاحياتها. للمدير العام وحده. الأدوار الأساسية لا تُحذف ولا يتغير اسمها. */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 2;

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
        return __('Roles');
    }

    public static function getModelLabel(): string
    {
        return __('Role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Roles');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label(__('Role name (technical)'))
                        ->required()
                        ->maxLength(100)
                        ->regex('/^[a-z0-9_]+$/')
                        ->helperText(__('Lowercase English letters, digits and underscores, e.g. editor.'))
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('guard_name', 'web'))
                        ->disabled(fn (?Role $record) => $record && in_array($record->name, PermissionLabels::CORE_ROLES, true)),
                    Forms\Components\Hidden::make('guard_name')->default('web'),
                    Forms\Components\Placeholder::make('super_note')
                        ->hiddenLabel()
                        ->content(__('Super admin always has full access to the administration, whatever is ticked here.'))
                        ->visible(fn (?Role $record) => $record?->name === 'super_admin'),
                    Forms\Components\CheckboxList::make('permissions')
                        ->label(__('Permissions'))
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
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Role'))
                    ->formatStateUsing(fn (string $state) => PermissionLabels::role($state))
                    ->description(fn (Role $record) => $record->name),
                Tables\Columns\TextColumn::make('permissions_count')->label(__('Permissions'))->counts('permissions')->badge(),
                Tables\Columns\TextColumn::make('users_count')
                    ->label(__('Users'))
                    ->state(fn (Role $record) => $record->users()->count())
                    ->badge(),
                Tables\Columns\IconColumn::make('books_manage')
                    ->label(__('Uploads books'))
                    ->state(fn (Role $record) => in_array($record->name, ['super_admin', 'admin'], true) || $record->hasPermissionTo('books.manage'))
                    ->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->hidden(fn (Role $record) => in_array($record->name, PermissionLabels::CORE_ROLES, true)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
