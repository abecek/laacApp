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
class PublicUserSupportTicketStatusChangedNotification extends Notification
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
        $statusLabel = str((string) $this->ticket->getRawOriginal('status'))->headline()->toString();

        return (new MailMessage)
            ->subject('Your LAAC support ticket is now '.$statusLabel)
            ->greeting('Hello '.$user->nickname)
            ->line('Your support ticket '.$this->ticket->reference().' changed status to '.$statusLabel.'.')
            ->action(
                'Open support ticket',
                route(
                    'account.support.show',
                    $this->ticket
                )
            )
            ->line('You can review the latest thread details from your account panel.');
    }
}
