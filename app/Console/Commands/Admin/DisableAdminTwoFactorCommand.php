<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Application\Auth\ManageAdminTwoFactorAuthentication;
use App\Models\AdminUser;
use Illuminate\Console\Command;

final class DisableAdminTwoFactorCommand extends Command
{
    protected $signature = 'admin:two-factor:disable
        {email : Exact admin email address}
        {--force : Disable without an interactive confirmation}';

    protected $description = 'Emergency-disable authenticator-app MFA for one admin and revoke all of their sessions.';

    /**
     * Clear one locked-out administrator's factor after an explicit server-side confirmation.
     */
    public function handle(ManageAdminTwoFactorAuthentication $manager): int
    {
        $email = trim((string) $this->argument('email'));
        $adminUser = AdminUser::query()->where('email', $email)->first();

        if (! $adminUser instanceof AdminUser) {
            $this->components->error('No admin user exists with that exact email address.');

            return self::FAILURE;
        }

        if (! $adminUser->hasStoredAppAuthenticationMaterial()) {
            $this->components->warn('Authenticator-app MFA is not enabled for this admin user.');

            return self::SUCCESS;
        }

        if (
            ! (bool) $this->option('force')
            && ! $this->confirm(
                "Disable MFA and revoke every admin session for [{$adminUser->email}]?",
            )
        ) {
            $this->components->info('No changes were made.');

            return self::SUCCESS;
        }

        $manager->emergencyDisable($adminUser);
        $this->components->info(
            'MFA was disabled and all admin sessions were revoked. Required MFA will be enrolled at next login.',
        );

        return self::SUCCESS;
    }
}
