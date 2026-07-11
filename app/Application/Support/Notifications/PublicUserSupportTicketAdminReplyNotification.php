<?php

declare(strict_types=1);

namespace App\Application\Support\Notifications;

use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
class PublicUserSupportTicketAdminReplyNotification extends Notification
{
    public function __construct(
        private readonly SupportTicket $ticket,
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
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('New reply to your LAAC support ticket')
            ->greeting('Hello '.$user->nickname)
            ->line('Support replied to your ticket '.$this->ticket->reference().'.')
            ->line('Subject: '.$this->ticket->subject)
            ->action(
                'Open support ticket',
                route(
                    'account.support.show',
                    $this->ticket
                )
            )
            ->line('You can continue the conversation from your account panel.');
    }
}
