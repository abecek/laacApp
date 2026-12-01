<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GuildHouseRentReviewNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $houseId,
        private readonly string $houseName,
        private readonly int $amount,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Explain why the guild house rent is now awaiting an administrator's decision. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)->subject(__('Guild house rent is under review'))
            ->line(__(':house has overdue rent of :amount gold.', [
                'house' => $this->houseName,
                'amount' => number_format($this->amount),
            ]))
            ->line(__('The rent collection attempts and payment protection have ended. '
                .'An administrator will review the case.'))
            ->action(__('View guild house'), public_canonical_route('houses.show', ['houseId' => $this->houseId]).'#house-rent');
    }
}
