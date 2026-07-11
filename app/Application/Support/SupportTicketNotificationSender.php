<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Notifications\GuestSupportTicketAdminReplyNotification;
use App\Application\Support\Notifications\GuestSupportTicketStatusChangedNotification;
use App\Application\Support\Notifications\PublicUserSupportTicketAdminReplyNotification;
use App\Application\Support\Notifications\PublicUserSupportTicketStatusChangedNotification;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SupportTicketNotificationSender
{
    public function __construct(
        private readonly SupportGuestThreadAccessManager $guestLinks,
    ) {}

    public function sendAdminReplyNotification(SupportTicket $ticket): SupportTicketEmailDeliveryStatus
    {
        try {
            if ($ticket->publicUser instanceof User) {
                $ticket->publicUser->notify(new PublicUserSupportTicketAdminReplyNotification($ticket));

                return SupportTicketEmailDeliveryStatus::Sent;
            }

            $email = $ticket->contact_email;

            if (! is_string($email) || $email === '') {
                return SupportTicketEmailDeliveryStatus::NotSent;
            }

            $guestLink = $this->guestLinks->issueForTicket($ticket);

            Notification::route('mail', $email)->notify(
                new GuestSupportTicketAdminReplyNotification($ticket, $guestLink->rawToken, $guestLink->expiresAt),
            );

            return SupportTicketEmailDeliveryStatus::Sent;
        } catch (Throwable $exception) {
            report($exception);

            return SupportTicketEmailDeliveryStatus::SendingFailed;
        }
    }

    public function sendStatusChangedNotification(SupportTicket $ticket): void
    {
        try {
            if ($ticket->publicUser instanceof User) {
                $ticket->publicUser->notify(new PublicUserSupportTicketStatusChangedNotification($ticket));

                return;
            }

            $email = $ticket->contact_email;

            if (! is_string($email) || $email === '') {
                return;
            }

            $guestLink = $this->guestLinks->issueForTicket($ticket);

            Notification::route('mail', $email)->notify(
                new GuestSupportTicketStatusChangedNotification($ticket, $guestLink->rawToken, $guestLink->expiresAt),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
