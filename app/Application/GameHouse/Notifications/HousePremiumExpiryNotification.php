<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use App\Application\GameHouse\Rent\AdvanceGuildHousePremium;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class HousePremiumExpiryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $houseId,
        private readonly string $houseName,
        private readonly string $characterName,
        private readonly int $protectedUntil,
        private readonly string $reason,
        private readonly string $state,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Send the private deadline or explain the consequence for the guild house. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        $guildHouse = $this->reason === AdvanceGuildHousePremium::REASON;
        $message = $guildHouse
            ? __('Premium is inactive for :character, the guild leader responsible for :house. '
                .'The guild keeps the house during review.', [
                    'character' => $this->characterName,
                    'house' => $this->houseName,
                ])
            : __('Premium is inactive for :character, the owner of :house.', [
                'character' => $this->characterName,
                'house' => $this->houseName,
            ]);
        $mail = (new MailMessage)->subject(__('House ownership premium notice'))->line($message);
        $date = gmdate('Y-m-d H:i', $this->protectedUntil);
        $mail->line(match (true) {
            $this->state === 'review' => __('An administrator is reviewing this guild house because the leader '
                .'did not renew premium before the deadline. Rent remains due.'),
            $guildHouse => __('Renew the leader’s premium before :date UTC to avoid an administrator review.', [
                'date' => $date,
            ]),
            default => __('Premium has expired. Renew it before :date UTC to keep this house.', ['date' => $date]),
        });

        return $mail->action(__('View house'), public_canonical_route('houses.show', ['houseId' => $this->houseId]));
    }
}
