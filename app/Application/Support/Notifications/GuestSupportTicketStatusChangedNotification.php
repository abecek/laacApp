<?php

declare(strict_types=1);

namespace App\Application\Support\Notifications;

use App\Models\Support\SupportTicket;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
class GuestSupportTicketStatusChangedNotification extends Notification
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
        $statusLabel = str((string) $this->ticket->getRawOriginal('status'))->headline()->toString();

        return (new MailMessage)
            ->subject('Your LAAC support ticket is now '.$statusLabel)
            ->line('Your support ticket '.$this->ticket->reference().' changed status to '.$statusLabel.'.')
            ->line('Your secure support thread link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Open support ticket', $this->threadUrl());
    }

    private function threadUrl(): string
    {
        return route('support.thread.show', [
            'ticket' => $this->ticket,
            'token' => $this->rawToken,
        ]);
    }
}
