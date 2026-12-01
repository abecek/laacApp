<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tell the mailbox owner that their game account was taken over through a reconstruction link.
 *
 * This is the only signal the real owner would get if a recycled or intercepted address were used, so it
 * is sent even though the flow requires no second verification step.
 *
 * @SuppressWarnings("PHPMD.LongClassName")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GameAccountReconstructionCompletedNotification extends Notification
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your game account was recovered'))
            ->line(__('A website account was created for your existing game account and its password was changed.'))
            ->line(__('You can now log in here and in the game with the password you just chose.'))
            ->action(__('Log in'), public_canonical_route('login.show'))
            ->line(__('Contact support immediately if you did not do this.'));
    }
}
