<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use App\Application\Admin\AdminPermissionChecker;
use App\Application\Auth\AdminTwoFactorConfiguration;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Models\AdminUser;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use InvalidArgumentException;
use UnitEnum;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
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
        $adminTwoFactorStatus = $this->adminTwoFactorStatus();
        $publicMfaStatus = $this->publicTwoFactorStatus();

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

    /**
     * Summarize admin MFA policy without exposing secrets, recovery hashes, or issuer details.
     *
     * @return array{label: string, color: 'danger'|'success'|'warning', description: string}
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

        return [
            'label' => $unenrolledCount === 0 ? 'required, fully enrolled' : 'required, enrollment pending',
            'color' => $unenrolledCount === 0 ? 'success' : 'warning',
            'description' => $unenrolledCount === 0
                ? 'Every admin identity has configured authenticator-app MFA.'
                : "{$unenrolledCount} admin identity or identities must enroll at their next successful login.",
        ];
    }

    /** @return array{label: string, color: 'danger'|'success'|'warning', description: string} */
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
                'description' => 'Stored public-user TOTP enrollments are inactive and public logins use only passwords.',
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

        return [
            'label' => $unenrolledCount === 0 ? 'required, fully enrolled' : 'required, enrollment pending',
            'color' => $unenrolledCount === 0 ? 'success' : 'warning',
            'description' => $unenrolledCount === 0
                ? 'Every public identity has configured authenticator-app MFA.'
                : "{$unenrolledCount} public identity or identities must enroll before using protected account pages.",
        ];
    }
}
