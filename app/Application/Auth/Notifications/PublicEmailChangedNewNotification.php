<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PublicEmailChangedNewNotification extends Notification
{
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
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC email address was changed')
            ->greeting('Hello '.$user->nickname)
            ->line('This address is now the verified email for your LAAC account.')
            ->line('You will use it for future account logins and notifications.');
    }
}
