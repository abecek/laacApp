<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RunAdminSmtpDiagnostic;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

class TestPostfixEmailSendingAction
{
    public function __construct(
        private readonly AdminPermissionChecker $permissions,
        private readonly RunAdminSmtpDiagnostic $diagnostic,
    ) {}

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function make(): Action
    {
        return Action::make('testPostfixEmailSending')
            ->label('Test Postfix Email Sending')
            ->visible(fn (): bool => $this->permissions->currentAdminUser()?->isSuperAdmin() === true)
            ->requiresConfirmation()
            ->modalDescription(fn (): string => sprintf(
                'Send one test email to %s using the configured SMTP server.',
                $this->permissions->currentAdminUser()->email ?? 'your admin account',
            ))
            ->action(fn () => $this->run());
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    private function run(): void
    {
        $admin = $this->permissions->currentAdminUser();

        if ($admin === null) {
            throw new AuthorizationException;
        }

        $result = $this->diagnostic->run($admin);
        $notification = Notification::make()
            ->title($result['successful'] ? 'Email test passed' : 'Email test did not pass')
            ->body($result['message']);

        ($result['successful'] ? $notification->success() : $notification->danger())->send();
    }
}
