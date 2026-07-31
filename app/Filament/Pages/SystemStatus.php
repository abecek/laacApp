<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use InvalidArgumentException;
use UnitEnum;

class SystemStatus extends Page
{
    protected static ?string $navigationLabel = 'System Status';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 10;

    protected static string $routePath = '/system-status';

    protected ?string $heading = 'System Status';

    /**
     * Only admins with the technical status permission may see this page.
     */
    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView);
    }

    /**
     * Build a small read-only status page with Filament schema components.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function content(Schema $schema): Schema
    {
        $lookupIsReady = $this->recoveryKeyLookupIsConfigured();

        return $schema
            ->components([
                Section::make('Application')
                    ->schema([
                        Text::make('Environment: '.app()->environment()),
                        Text::make('Debug mode: '.(config('app.debug') ? 'enabled' : 'disabled')),
                    ]),
                Section::make('Runtime')
                    ->schema([
                        Text::make('PHP: '.PHP_VERSION),
                        Text::make('Laravel: '.app()->version()),
                    ]),
                Section::make('Account recovery')
                    ->schema([
                        Text::make(
                            'Recovery-key lookup: '.($lookupIsReady ? 'configured' : 'misconfigured'),
                        )
                            ->badge()
                            ->color($lookupIsReady ? 'success' : 'danger'),
                        Text::make($lookupIsReady
                            ? 'Recovery-key generation, change, and use are available.'
                            : 'Recovery-key generation, change, and use are unavailable until the lookup secret is configured in .env and the configuration cache is rebuilt.'),
                    ]),
            ]);
    }

    /**
     * Report readiness without exposing lookup-key identifiers, material, or validation details.
     */
    private function recoveryKeyLookupIsConfigured(): bool
    {
        try {
            app(RecoveryKeyLookupConfiguration::class)->ensureIsValid();
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }
}
