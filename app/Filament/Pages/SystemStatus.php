<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use App\Application\Admin\AdminPermissionChecker;
use App\Application\Auth\AdminTwoFactorConfiguration;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Configuration\ReadCacheRuntimeStatus;
use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameCharacter\Creation\ReadCharacterCreationConfiguration;
use App\Application\GameDatabase\Data\GameDatabaseTestResult;
use App\Application\GameDatabase\GameDatabaseConnectionConfiguration;
use App\Application\GameDatabase\RunAdminGameDatabaseDiagnostic;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameSyncOperationsLogger;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Domain\GameDatabase\GameDatabaseTransport;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Filament\Pages\Sections\CharacterCreationStatusSection;
use App\Filament\Pages\Sections\GameBridgeStatusSection;
use App\Filament\Pages\Sections\HouseStatusSection;
use App\Filament\Pages\Sections\ItemShopStatusSection;
use App\Filament\Support\TestPostfixEmailSendingAction;
use App\Models\AdminUser;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\CircularDependencyException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use UnitEnum;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
class SystemStatus extends Page
{
    protected static ?string $navigationLabel = 'System Status';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 10;

    protected static string $routePath = '/system-status';

    protected ?string $heading = 'System Status';

    /** @var array{enabled: bool, mode: string, templates: int, issues: list<string>, databaseChecked: bool}|null */
    #[Locked]
    public ?array $creationDiagnostic = null;

    /** @var array{ready: bool, description: string}|null */
    #[Locked]
    public ?array $bridgeDiagnostic = null;

    /**
     * Only admins with the technical status permission may see this page.
     */
    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView);
    }

    /**
     * Separate operational prerequisites/security from optional game features, critical configuration first.
     *
     * @throws QueryException If MFA enrollment counts or game-account integration counts cannot be read.
     * @throws BindingResolutionException If a configuration/status service cannot be resolved.
     * @throws CircularDependencyException If resolving a status service encounters a dependency cycle.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function content(Schema $schema): Schema
    {
        $lookupIsReady = $this->recoveryKeyLookupIsConfigured();
        $adminTwoFactorStatus = $this->adminTwoFactorStatus();
        $publicMfaStatus = $this->publicTwoFactorStatus();
        $gameDatabaseStatus = $this->gameDatabaseConfigurationStatus();
        $gameDriverStatus = $this->gameDriverConfigurationStatus();
        $gameAccountStatus = $this->gameAccountIntegrationStatus();
        $cacheStatus = app(ReadCacheRuntimeStatus::class)->read();

        $infrastructure = [
            Section::make('Application')
                ->schema([
                    Text::make('Environment: '.app()->environment()),
                    Text::make('Debug mode: '.(config('app.debug') ? 'enabled' : 'disabled')),
                ]),
            Section::make('Game database')
                ->schema([
                    Text::make('Transport: '.$gameDatabaseStatus['label'])
                        ->badge()
                        ->color($gameDatabaseStatus['color']),
                    Text::make($gameDatabaseStatus['description']),
                ]),
            Section::make('Game driver')
                ->schema([
                    Text::make('Driver: '.$gameDriverStatus['label'])
                        ->badge()
                        ->color($gameDriverStatus['color']),
                    Text::make($gameDriverStatus['description']),
                ]),
            Section::make('Admin two-factor authentication')
                ->schema([
                    Text::make('Admin TOTP: '.$adminTwoFactorStatus['label'])
                        ->badge()
                        ->color($adminTwoFactorStatus['color']),
                    Text::make($adminTwoFactorStatus['description']),
                ]),
            Section::make('Public-user two-factor authentication')
                ->schema([
                    Text::make('Public TOTP: '.$publicMfaStatus['label'])
                        ->badge()
                        ->color($publicMfaStatus['color']),
                    Text::make($publicMfaStatus['description']),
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
                        : 'Recovery-key generation, change, and use are unavailable until the lookup secret is '
                            .'configured in .env and the configuration cache is rebuilt.'),
                ]),
            Section::make('Runtime')
                ->schema([
                    Text::make('PHP: '.PHP_VERSION),
                    Text::make('Laravel: '.app()->version()),
                    Text::make($cacheStatus['label'])->badge()->color($cacheStatus['color']),
                ]),
        ];
        $canProbe = $this->currentAdminIsSuperAdmin();
        $features = [
            Section::make('Game accounts')->schema([
                Text::make('Integration: '.$gameAccountStatus['label'])
                    ->badge()->color($gameAccountStatus['color']),
                Text::make($gameAccountStatus['description']),
                app(CharacterCreationStatusSection::class)->make($this, $canProbe),
            ]),
            app(GameBridgeStatusSection::class)->make($this, $canProbe),
            app(HouseStatusSection::class)->make(),
            app(ItemShopStatusSection::class)->make($canProbe),
        ];

        return $schema->components([
            Tabs::make('System status')->columnSpanFull()->tabs([
                Tab::make('Infrastructure & security')->id('infrastructure')->schema($infrastructure),
                Tab::make('Features')->id('features')->schema($features),
            ])->persistTabInQueryString('status-tab'),
        ]);
    }

    /**
     * Delegate explicit remote validation to the authorized application service and refresh displayed results.
     *
     * @throws AuthorizationException If a non-super admin invokes the probe directly.
     */
    public function validateCharacterCreation(): void
    {
        $this->creationDiagnostic = app(ReadCharacterCreationConfiguration::class)
            ->testDatabase(app(AdminPermissionChecker::class)->currentAdminUser());
        // Text components hold values, so rebuild the cached schema after the probe.
        $this->cacheSchema('content');
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('testGameDatabaseSshTunnel')
                ->label('Test SSH tunnel')
                ->visible(fn (): bool => $this->currentAdminIsSuperAdmin() && $this->sshTunnelIsSelected())
                ->action(function (): void {
                    $this->runGameDatabaseDiagnostic('ssh');
                }),
            Action::make('testGameDatabaseConnection')
                ->label('Test game DB connection')
                ->visible(fn (): bool => $this->currentAdminIsSuperAdmin())
                ->action(function (): void {
                    $this->runGameDatabaseDiagnostic('database');
                }),
            app(TestPostfixEmailSendingAction::class)->make(),
        ];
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

    /**
     * Summarize admin MFA policy without exposing secrets, recovery hashes, or issuer details.
     *
     * @return array{label: string, color: 'danger'|'success'|'warning', description: string}
     *
     * @throws QueryException If the count of unenrolled admin identities cannot be read.
     */
    private function adminTwoFactorStatus(): array
    {
        $configuration = app(AdminTwoFactorConfiguration::class);

        try {
            $configuration->ensureIsValid();
        } catch (InvalidArgumentException) {
            return [
                'label' => 'misconfigured',
                'color' => 'danger',
                'description' => 'Admin MFA is unavailable until its environment configuration is corrected.',
            ];
        }

        if (! $configuration->enabled()) {
            return [
                'label' => 'globally disabled',
                'color' => 'warning',
                'description' => 'Admin logins currently require only the primary credential.',
            ];
        }

        if (! $configuration->required()) {
            return [
                'label' => 'enabled, optional',
                'color' => 'warning',
                'description' => 'Admins may enroll from their profile, but enrollment is not enforced.',
            ];
        }

        $unenrolledCount = AdminUser::query()
            ->whereNull('two_factor_secret')
            ->count();

        if ($unenrolledCount === 0) {
            return [
                'label' => 'required, fully enrolled',
                'color' => 'success',
                'description' => 'Every admin identity has configured authenticator-app MFA.',
            ];
        }

        return [
            'label' => 'required, enrollment pending',
            'color' => 'warning',
            'description' => "{$unenrolledCount} admin identity or identities must enroll "
                .'at their next successful login.',
        ];
    }

    /**
     * @return array{label: string, color: 'danger'|'success'|'warning', description: string}
     *
     * @throws QueryException If the count of unenrolled verified public users cannot be read.
     */
    private function publicTwoFactorStatus(): array
    {
        $configuration = app(PublicTwoFactorConfiguration::class);

        try {
            $configuration->ensureIsValid();
        } catch (InvalidArgumentException) {
            return [
                'label' => 'misconfigured',
                'color' => 'danger',
                'description' => 'Public-user MFA is unavailable until its environment configuration is corrected.',
            ];
        }

        if (! $configuration->enabled()) {
            return [
                'label' => 'globally disabled',
                'color' => 'warning',
                'description' => 'Stored public-user TOTP enrollments are inactive '
                    .'and public logins use only passwords.',
            ];
        }

        if (! $configuration->required()) {
            return [
                'label' => 'enabled, optional',
                'color' => 'warning',
                'description' => 'Public users may enroll from Account Security, but enrollment is not enforced.',
            ];
        }

        $unenrolledCount = User::query()
            ->where('status', PublicUserStatus::Active)
            ->whereNotNull('email_verified_at')
            ->whereNull('two_factor_secret')
            ->count();

        if ($unenrolledCount === 0) {
            return [
                'label' => 'required, fully enrolled',
                'color' => 'success',
                'description' => 'Every public identity has configured authenticator-app MFA.',
            ];
        }

        return [
            'label' => 'required, enrollment pending',
            'color' => 'warning',
            'description' => "{$unenrolledCount} public identity or identities must enroll "
                .'before using protected account pages.',
        ];
    }

    /** @return array{label: string, color: 'danger'|'success', description: string} */
    private function gameDatabaseConfigurationStatus(): array
    {
        $configuration = app(GameDatabaseConnectionConfiguration::class);

        try {
            $configuration->ensureIsValid();
            $transport = $configuration->transport();
        } catch (InvalidArgumentException) {
            return [
                'label' => 'misconfigured',
                'color' => 'danger',
                'description' => 'Game database operations are unavailable '
                    .'until the environment configuration is corrected.',
            ];
        }

        return [
            'label' => $transport === GameDatabaseTransport::SshTunnel ? 'SSH tunnel configured' : 'direct configured',
            'color' => 'success',
            'description' => $transport === GameDatabaseTransport::SshTunnel
                ? 'The persistent tunnel and database login can be tested separately by a super admin.'
                : 'The game database is configured for direct access; SSH is not used.',
        ];
    }

    /**
     * @return array{label: string, color: 'danger'|'success'|'warning', description: string}
     *
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     */
    private function gameDriverConfigurationStatus(): array
    {
        try {
            $configuration = app(GameDriverConfiguration::class);
            $descriptor = app(ResolveActiveGameDriver::class)->resolve()->descriptor();

            if ($descriptor->key === 'null') {
                return [
                    'label' => 'globally disabled',
                    'color' => 'warning',
                    'description' => 'No engine-specific driver is active '
                        .'and scheduled game-data reads remain disabled.',
                ];
            }

            $capabilities = array_map(
                static fn (GameDriverCapability $capability): string => $capability->value,
                $descriptor->capabilities,
            );

            return [
                'label' => $descriptor->key.' / '.$descriptor->profile,
                'color' => 'success',
                'description' => sprintf(
                    'Package %s serves server %s through driver API %d with capabilities: %s.',
                    $descriptor->packageName,
                    $configuration->serverKey(),
                    $descriptor->apiVersion,
                    $capabilities === [] ? 'none' : implode(', ', $capabilities),
                ),
            ];
        } catch (GameDriverOperationException $exception) {
            app(GameSyncOperationsLogger::class)->driverResolutionFailed($exception);
            $misconfigured = in_array($exception->failureCategory, [
                GameDriverFailureCategory::ConfigurationInvalid,
                GameDriverFailureCategory::DriverNotRegistered,
                GameDriverFailureCategory::DriverApiIncompatible,
            ], true);

            return [
                'label' => $misconfigured ? 'misconfigured' : 'unavailable',
                'color' => 'danger',
                'description' => sprintf(
                    'Game-driver operations are unavailable. Failure category: %s.',
                    $exception->failureCategory->value,
                ),
            ];
        }
    }

    /**
     * @return array{label: string, color: 'danger'|'success'|'warning', description: string}
     *
     * @throws QueryException If integration-state counts cannot be read from local account links.
     */
    private function gameAccountIntegrationStatus(): array
    {
        try {
            $configuration = app(GameAccountConfiguration::class);
            $configuration->ensureIsValid();
        } catch (InvalidArgumentException|BindingResolutionException|CircularDependencyException) {
            return [
                'label' => 'misconfigured',
                'color' => 'danger',
                'description' => 'Runtime game-account writes are unavailable until configuration is corrected.',
            ];
        }

        if (! $configuration->enabled()) {
            return [
                'label' => 'disabled',
                'color' => 'warning',
                'description' => 'LAAC identities are created without provisioning or changing engine accounts.',
            ];
        }

        $serverKey = (string) config('game-driver.server_key');
        $active = UserGameAccountLink::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountLinkStatus::Active)
            ->count();
        $pendingVerification = UserGameAccountLink::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountLinkStatus::PendingEmailVerification)
            ->count();
        $requiresAttention = UserGameAccountLink::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountLinkStatus::ReconciliationRequired)
            ->count();

        return [
            'label' => $requiresAttention === 0 ? 'enabled' : 'attention required',
            'color' => $requiresAttention === 0 ? 'success' : 'danger',
            'description' => sprintf(
                '%d active; %d awaiting email verification; %d require reconciliation. '
                    .'Runtime writes use separate game DB credentials.',
                $active,
                $pendingVerification,
                $requiresAttention,
            ),
        ];
    }

    private function currentAdminIsSuperAdmin(): bool
    {
        return (bool) app(AdminPermissionChecker::class)->currentAdminUser()?->isSuperAdmin();
    }

    private function sshTunnelIsSelected(): bool
    {
        try {
            return app(GameDatabaseConnectionConfiguration::class)->transport()
                === GameDatabaseTransport::SshTunnel;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Delegate privileged probes to the application layer and expose only its sanitized result.
     */
    private function runGameDatabaseDiagnostic(string $diagnostic): void
    {
        $adminUser = Filament::auth()->user();

        if (! $adminUser instanceof AdminUser) {
            return;
        }

        $runner = app(RunAdminGameDatabaseDiagnostic::class);
        $result = $diagnostic === 'ssh'
            ? $runner->testSshTunnel($adminUser)
            : $runner->testDatabaseConnection($adminUser);

        $this->sendGameDatabaseDiagnosticNotification($result);
    }

    private function sendGameDatabaseDiagnosticNotification(GameDatabaseTestResult $result): void
    {
        $notification = Notification::make()
            ->title($result->status === GameDatabaseTestStatus::Successful ? 'Diagnostic passed' : 'Diagnostic result')
            ->body($result->message);

        if ($result->status === GameDatabaseTestStatus::Successful) {
            $notification->success()->send();

            return;
        }

        if ($result->status === GameDatabaseTestStatus::NotApplicable) {
            $notification->warning()->send();

            return;
        }

        $notification->danger()->send();
    }
}
