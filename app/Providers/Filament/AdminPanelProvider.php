<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Application\Admin\AdminPanelPath;
use App\Application\Auth\AdminTwoFactorConfiguration;
use App\Filament\Auth\AdminAppAuthentication;
use App\Filament\Auth\AdminLogin;
use App\Filament\Pages\AdminDashboard;
use App\Filament\Widgets\LaacInfoWidget;
use App\Http\Middleware\AddContentSecurityPolicy;
use App\Http\Middleware\AuthenticateAdminSession;
use App\Http\Middleware\EnsureAdminSessionIsCurrent;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class AdminPanelProvider extends PanelProvider
{
    /**
     * Configure the admin-only Filament panel and discover permission-protected business resources.
     */
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path(app(AdminPanelPath::class)->path())
            ->authGuard('admin')
            ->login(AdminLogin::class)
            ->profile()
            ->favicon(asset('admin-favicon.svg'))
            ->viteTheme([
                'resources/css/filament/admin/theme.css',
                'resources/js/app.js',
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->navigationGroups([
                'System',
                'Content',
                'Users',
                'Item Shop',
                'Support',
            ])
            ->pages([
                AdminDashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                LaacInfoWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateAdminSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                AddContentSecurityPolicy::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAdminSessionIsCurrent::class,
            ])
            ->persistentMiddleware([
                AuthenticateAdminSession::class,
                EnsureAdminSessionIsCurrent::class,
            ]);

        $twoFactor = app(AdminTwoFactorConfiguration::class);

        if (! $twoFactor->enabled()) {
            return $panel;
        }

        return $panel->multiFactorAuthentication([
            AdminAppAuthentication::make()
                ->recoverable()
                ->recoveryCodeCount($twoFactor->recoveryCodeCount())
                ->codeWindow($twoFactor->codeWindow())
                ->brandName($twoFactor->issuer()),
        ], isRequired: $twoFactor->required());
    }
}
