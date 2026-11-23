<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use App\Application\GameHouse\Rent\AdvanceGuildHousePremium;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class HouseRentRepossessionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Keep the legacy serialized property readable by workers during deployment.
    private bool $guildHouse = false;

    private string $reason = 'rent';

    private ?int $itemRecipientUserId = null;

    public function __construct(
        private readonly string $houseLabel,
        string $reason = 'rent',
        ?int $itemRecipientUserId = null,
    ) {
        $this->guildHouse = $reason !== 'rent';
        $this->reason = $reason;
        $this->itemRecipientUserId = $itemRecipientUserId;
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Explain the confirmed loss and link to the player's account. */
    public function toMail(object $notifiable): MailMessage
    {
        $guildHouse = $this->guildHouse || $this->reason !== 'rent';
        $subject = $guildHouse ? 'Your guild lost its house' : 'You lost your house';
        $body = $this->reason === AdvanceGuildHousePremium::REASON
            ? ':house returned to the pool of available houses because the guild leader did not renew premium.'
            : ':house returned to the pool of available houses because the rent remained unpaid.';
        $message = (new MailMessage)->subject(__($subject))->line(__($body, ['house' => $this->houseLabel]))
            ->action(__('My Account'), route('account.dashboard'));
        if ($guildHouse && ($this->itemRecipientUserId === null
            || ($notifiable instanceof User && $this->itemRecipientUserId === $notifiable->id))) {
            $message->line(__('Movable items from the guild house were sent to your character’s depot or inbox.'));
        }

        return $message;
    }
}
