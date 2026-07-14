<?php

declare(strict_types=1);

namespace App\Application\Support\Notifications;

use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicUserSupportTicketCreatedNotification extends Notification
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
            ->subject('Your LAAC support ticket was created')
            ->greeting('Hello '.$user->nickname)
            ->line('Your support ticket '.$this->ticket->reference().' was created.')
            ->line('Subject: '.$this->ticket->subject)
            ->action('Open support ticket', route('account.support.show', $this->ticket))
            ->line('You can follow the conversation from your account panel.');
    }
}
