<?php

declare(strict_types=1);

namespace App\Application\Support\Notifications;

use App\Models\Support\SupportTicket;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuestSupportTicketAdminReplyNotification extends Notification
{
    public function __construct(
        private readonly SupportTicket $ticket,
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

    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)
            ->subject('New reply to your LAAC support ticket')
            ->line('Support replied to your ticket '.$this->ticket->reference().'.')
            ->line('Subject: '.$this->ticket->subject)
            ->line('Your secure support thread link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Open support ticket', $this->threadUrl())
            ->line('If the link expires, a fresh one will be included in the next support reply email.');
    }

    private function threadUrl(): string
    {
        return route('support.thread.show', [
            'ticket' => $this->ticket,
            'token' => $this->rawToken,
        ]);
    }
}
