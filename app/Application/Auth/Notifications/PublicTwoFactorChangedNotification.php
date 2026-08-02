<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
final class PublicTwoFactorChangedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $event) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Two-factor authentication changed'))
            ->line($this->message())
            ->line(__('If you did not perform this action, contact the server administration immediately.'));
    }

    private function message(): string
    {
        return match ($this->event) {
            'enabled' => __('Authenticator-app two-factor authentication was enabled on your account.'),
            'disabled' => __('Authenticator-app two-factor authentication was disabled on your account.'),
            'recovery_codes_regenerated' => __('New two-factor recovery codes were generated for your account.'),
            'admin_reset' => __('An administrator reset two-factor authentication on your account.'),
            'recovery_key_reset' => __('Two-factor authentication was reset using your account recovery key.'),
            default => __('The two-factor authentication state of your account changed.'),
        };
    }
}
