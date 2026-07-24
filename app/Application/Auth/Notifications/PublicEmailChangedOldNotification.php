<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\Auth\UserEmailChangeRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PublicEmailChangedOldNotification extends Notification
{
    public function __construct(
        private readonly User $user,
        private readonly UserEmailChangeRequest $request,
        private readonly string $securityToken,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)
            ->subject('Your LAAC account email was changed')
            ->greeting('Hello '.$this->user->nickname)
            ->line('Your account email change was confirmed by the new mailbox.')
            ->line('If you requested this change, no further action is required.')
            ->action('This was not me', route('account.email.security.show', [
                'emailChangeRequest' => $this->request,
                'token' => $this->securityToken,
            ]));
    }
}
