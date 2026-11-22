<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Notifications;

use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Models\GameHouse\GuildHouseSaleApprovalMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GuildHouseSaleApprovalNotification extends Notification
{
    public function __construct(private readonly GuildHouseSaleApprovalMail $mail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Link the approver directly to the sale for review in the admin panel. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        $url = HouseAuctionResource::getUrl('view', ['record' => $this->mail->auction_id], panel: 'admin');
        $house = e($this->mail->house_name);
        $guild = e($this->mail->guild_name);

        return (new MailMessage)
            ->subject('Guild house sale submitted for approval')
            ->line("The leader of {$guild} submitted the sale of {$house} for approval.")
            ->line("Submitted listing revision: {$this->mail->listing_revision}")
            ->action('Review guild house sale', $url);
    }
}
