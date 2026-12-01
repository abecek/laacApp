<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\Auth\UserTwoFactorResetRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class PublicTwoFactorResetRequestedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly UserTwoFactorResetRequest $resetRequest,
        #[SensitiveParameter] private readonly string $securityToken,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Two-factor authentication reset requested'))
            ->line(__('Your account recovery key was used to request a two-factor authentication reset.'))
            ->line(__('The reset is scheduled for :time. Your current authenticator remains active until then.', [
                'time' => $this->resetRequest->activates_at->format('Y-m-d H:i:s T'),
            ]))
            ->action(
                __('This was not me'),
                public_canonical_route('two-factor.recovery.cancel.show', [
                    'resetRequest' => $this->resetRequest,
                    'token' => $this->securityToken,
                ]),
            )
            ->line(__('Cancel the request before it is processed if you did not initiate it.'));
    }
}
