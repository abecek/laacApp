<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\Auth\UserEmailChangeRequest;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PublicEmailChangeSecurityNotification extends Notification
{
    public function __construct(
        private readonly User $user,
        private readonly UserEmailChangeRequest $request,
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Let the current mailbox cancel a pending request or report it after confirmation.
     */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)
            ->subject('LAAC account email change requested')
            ->greeting('Hello '.$this->user->nickname)
            ->line('A change of your account email was requested.')
            ->line('The current address remains active until the new mailbox confirms the request.')
            ->line('The request expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Review security action', route('account.email.security.show', [
                'emailChangeRequest' => $this->request,
                'token' => $this->rawToken,
            ]))
            ->line('Use the security action immediately if you did not request this change.');
    }
}
