<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use App\Models\GameHouse\HouseOutbidMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class HouseOutbidNotification extends Notification
{
    public function __construct(private readonly HouseOutbidMail $event) {}

    /** Delivery is handled by the durable outbox job, not another independently queued notification. */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Do not name the other bidder or promise a refund before the game confirms it. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        $characterName = e($this->event->character_name);
        $houseName = e($this->event->house_name);
        // The query hint survives guest -> login redirects; URL fragments never reach the server.
        $myBidsUrl = route('account.dashboard', ['section' => 'my-house-bids']).'#my-house-bids';

        return (new MailMessage)
            ->subject('Your house auction bid has been outbid')
            ->line('Your character '.$characterName.' has been outbid on '.$houseName.'.')
            ->line('Your bid: '.number_format($this->event->bid_amount).' gold.')
            ->line('The higher accepted bid: '.number_format($this->event->higher_amount).' gold.')
            ->line('Your refund is processed separately. Check My Account for its confirmed status.')
            ->action('View my house bids', $myBidsUrl);
    }
}
