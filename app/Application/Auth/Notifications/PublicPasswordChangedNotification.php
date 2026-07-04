<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicPasswordChangedNotification extends Notification
{
    /**
     * Send security notifications through mail after a confirmed password mutation.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a post-change notice without including password, token, or session material.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC password was changed')
            ->greeting('Hello '.$user->nickname)
            ->line('The password for your account was changed successfully.')
            ->line('If you made this change, no further action is required.')
            ->line('If you did not make this change, contact support immediately.');
    }
}
