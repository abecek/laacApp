<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Filament\Resources\AdminUsers\Pages\CreateAdminUser;
use App\Filament\Resources\AdminUsers\Pages\EditAdminUser;
use App\Filament\Resources\AdminUsers\Pages\ListAdminUsers;
use App\Filament\Resources\AdminUsers\Pages\ViewAdminUser;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class AdminUserResource extends Resource
{
    protected static ?string $model = AdminUser::class;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Admin Users';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nickname')
                    ->required()
                    ->maxLength(32)
                    ->unique(AdminUser::class, 'nickname')
                    ->disabledOn(['edit', 'view'])
                    ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(AdminUser::class, 'email')
                    ->disabledOn(['edit', 'view'])
                    ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                TextInput::make('password')
                    ->password()
                    ->required()
                    ->minLength(10)
                    ->maxLength(255)
                    ->visibleOn('create'),
                TextInput::make('password_confirmation')
                    ->password()
                    ->required()
                    ->same('password')
                    ->visibleOn('create'),
                Select::make('status')
                    ->options(self::statusOptions())
                    ->required()
                    ->default(AdminUserStatus::Active->value)
                    ->visibleOn('edit'),
                Select::make('role_key')
                    ->label('Role')
                    ->options(self::activationRoleKeyOptions())
                    ->default(AdminRoleKey::SuperAdmin->value)
                    ->required()
                    ->visibleOn('create'),
                Select::make('role_ids')
                    ->label('Roles')
                    ->multiple()
                    ->options(self::roleIdOptions())
                    ->visibleOn('edit')
                    ->disabled(fn (): bool => ! self::canUpdateRoles())
                    ->dehydrated(fn (): bool => self::canUpdateRoles()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nickname')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('roles.key')
                    ->label('Roles')
                    ->badge(),
                TextColumn::make('latestLoginActivityEvent.created_at')
                    ->label('Last Login At')
                    ->dateTime(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (AdminUser $record): bool => self::canEdit($record)),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('nickname'),
                TextEntry::make('email'),
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('roles.key')
                    ->label('Roles')
                    ->badge(),
                TextEntry::make('latestLoginActivityEvent.created_at')
                    ->label('Last Login At')
                    ->state(fn (AdminUser $record) => $record->loadMissing('latestLoginActivityEvent')
                        ->latestLoginActivityEvent?->created_at)
                    ->dateTime(),
                TextEntry::make('email_verified_at')
                    ->dateTime(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminUsersView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminUsersCreate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminUsersUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            AdminUserStatus::PendingActivation->value => 'Pending activation',
            AdminUserStatus::Active->value => 'Active',
            AdminUserStatus::Disabled->value => 'Disabled',
            AdminUserStatus::Deleted->value => 'Deleted',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function roleIdOptions(): array
    {
        return AdminRole::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function roleKeyOptions(): array
    {
        return AdminRole::query()
            ->orderBy('name')
            ->pluck('name', 'key')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function activationRoleKeyOptions(): array
    {
        return AdminRole::query()
            ->where(function ($query): void {
                $query
                    ->where('key', AdminRoleKey::SuperAdmin->value)
                    ->orWhereHas(
                        'permissions',
                        fn ($permissionsQuery) => $permissionsQuery->where(
                            'key',
                            AdminPermissionKey::AdminAccess->value,
                        ),
                    );
            })
            ->orderBy('name')
            ->pluck('name', 'key')
            ->all();
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListAdminUsers::route('/'),
            'create' => CreateAdminUser::route('/create'),
            'view' => ViewAdminUser::route('/{record}'),
            'edit' => EditAdminUser::route('/{record}/edit'),
        ];
    }

    public static function canUpdateRoles(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminUsersRolesUpdate);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('latestLoginActivityEvent');
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }
}
