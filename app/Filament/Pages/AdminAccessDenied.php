<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class AdminAccessDenied extends Page
{
    protected static ?string $navigationLabel = 'Access Denied';

    protected static ?int $navigationSort = 999;

    protected static ?string $slug = 'access-denied';

    protected ?string $heading = 'Access Denied';

    /**
     * Keep a non-looping panel destination for active admins who have no page-level permissions yet.
     */
    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::AdminAccess);
    }

    /**
     * Register this fallback only when no regular admin page is reachable.
     */
    public static function shouldRegisterNavigation(): bool
    {
        $permissionChecker = app(AdminPermissionChecker::class);

        foreach (self::regularPagePermissions() as $permission) {
            if ($permissionChecker->currentCan($permission)) {
                return false;
            }
        }

        return self::canAccess();
    }

    /**
     * Render a small explanation without exposing any privileged admin data.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('No admin pages available')
                    ->schema([
                        Text::make(
                            'Your admin account is active, but it does not have permission to view any admin pages.',
                        ),
                        Text::make('Ask a super admin to assign an admin role with page-level permissions.'),
                    ]),
            ]);
    }

    /**
     * Give admins a clear way out when this fallback page is their only reachable destination.
     *
     * @return list<Action>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('logout')
                ->label(__('filament-panels::layout.actions.logout.label'))
                ->icon(Heroicon::ArrowLeftEndOnRectangle)
                ->url(Filament::getLogoutUrl())
                ->postToUrl(),
        ];
    }

    /**
     * List permissions that provide a real landing page in the current admin foundation.
     *
     * @return list<AdminPermissionKey>
     */
    private static function regularPagePermissions(): array
    {
        return [
            AdminPermissionKey::AdminDashboardView,
            AdminPermissionKey::SystemStatusView,
            AdminPermissionKey::AdminUsersView,
            AdminPermissionKey::AdminRolesView,
            AdminPermissionKey::AdminPermissionsView,
            AdminPermissionKey::ContentView,
            AdminPermissionKey::ContentSeoView,
        ];
    }
}
