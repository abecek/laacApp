<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminRoles;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\AdminRoleManagementGuard;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminRoles\Pages\CreateAdminRole;
use App\Filament\Resources\AdminRoles\Pages\EditAdminRole;
use App\Filament\Resources\AdminRoles\Pages\ListAdminRoles;
use App\Filament\Resources\AdminRoles\Pages\ViewAdminRole;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class AdminRoleResource extends Resource
{
    protected static ?string $model = AdminRole::class;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Admin Roles';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')
                    ->required()
                    ->maxLength(128)
                    ->regex('/^[A-Za-z0-9_.-]+$/')
                    ->unique(table: AdminRole::class, column: 'key', ignoreRecord: true)
                    ->disabledOn(['edit', 'view'])
                    ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->maxLength(512)
                    ->rows(3),
                Select::make('permission_ids')
                    ->label('Permissions')
                    ->multiple()
                    ->options(self::permissionIdOptions())
                    ->disabled(fn (?AdminRole $record): bool => ! self::canUpdatePermissions($record))
                    ->dehydrated(fn (?AdminRole $record): bool => self::canUpdatePermissions($record)),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('permissions.key')
                    ->label('Permissions')
                    ->badge(),
                TextColumn::make('adminUsers.id')
                    ->label('Admins')
                    ->counts('adminUsers')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (AdminRole $record): bool => self::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (AdminRole $record): bool => self::canDelete($record))
                    ->before(
                        fn (AdminRole $record) => app(AdminRoleManagementGuard::class)->assertCanDeleteRole($record),
                    )
                    ->after(fn (AdminRole $record) => self::logRoleDeleted($record)),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminRolesView);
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
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminRolesCreate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::AdminRolesUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof AdminRole
            && $record->key !== AdminRoleKey::SuperAdmin->value
            && self::permissionChecker()->currentCan(AdminPermissionKey::AdminRolesDelete);
    }

    public static function canUpdatePermissions(?AdminRole $record = null): bool
    {
        if (! self::permissionChecker()->currentCan(AdminPermissionKey::AdminRolesPermissionsUpdate)) {
            return false;
        }

        if (! $record instanceof AdminRole) {
            return true;
        }

        return app(AdminRoleManagementGuard::class)->canEditPermissions($record);
    }

    /**
     * @return array<int, string>
     */
    public static function permissionIdOptions(): array
    {
        return AdminPermission::query()
            ->orderBy('key')
            ->pluck('key', 'id')
            ->all();
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListAdminRoles::route('/'),
            'create' => CreateAdminRole::route('/create'),
            'view' => ViewAdminRole::route('/{record}'),
            'edit' => EditAdminRole::route('/{record}/edit'),
        ];
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function logRoleDeleted(AdminRole $role): void
    {
        $actor = self::permissionChecker()->currentAdminUser();

        if ($actor === null) {
            return;
        }

        app(AdminActivityLogger::class)->adminRoleDeleted($actor, $role);
        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RoleDeleted,
            'admin_role',
            $role->getKey(),
            ['role_key' => $role->key],
        );
    }
}
