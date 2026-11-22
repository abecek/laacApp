<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use App\Models\GameHouse\HouseSaleMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class HouseSaleNotification extends Notification
{
    public function __construct(private readonly HouseSaleMail $notice) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Confirm only the outcome recorded by the game and disclose only the recipient's own transaction. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        $subject = match ($this->notice->event) {
            'guild_listing' => 'Your guild house has been listed for sale',
            'purchase' => 'Your house purchase is complete',
            'sale' => 'Your house sale is complete',
            'cancelled' => 'Your house sale was cancelled',
            'refund_pending' => 'Your house auction refund is pending',
            'refund' => 'Your house auction refund is confirmed',
            default => 'Your house auction status changed',
        };

        return (new MailMessage)->subject(__($subject))
            ->line(__($subject).'.')
            ->line(e($this->notice->house_name))
            ->action(__('View My Account'),
                route('account.dashboard')
            );
    }
}
