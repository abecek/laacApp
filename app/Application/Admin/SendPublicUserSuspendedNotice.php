<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Admin\Notifications\PublicUserSuspendedNotice;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SendPublicUserSuspendedNotice
{
    public function __construct(
        private readonly SupportGuestThreadAccessManager $guestLinks,
    ) {}

    public function send(User $user): void
    {
        try {
            $user->notify(new PublicUserSuspendedNotice($user));

            $this->sendEmailChangeReporterNotice($user);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function sendEmailChangeReporterNotice(User $user): void
    {
        /** @var UserEmailChangeRequest|null $changeRequest */
        $changeRequest = UserEmailChangeRequest::query()
            ->with('supportTicket')
            ->where('user_id', $user->getKey())
            ->whereNotNull('support_ticket_id')
            ->whereHas('supportTicket', function ($query): void {
                $query
                    ->whereIn('category', [
                        SupportTicketCategoryKey::EmailChangeSecurity->value,
                        SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity->value,
                    ])
                    ->where('public_access_mode', SupportTicketPublicAccessMode::ExternalSecurityReporter->value)
                    ->whereIn('status', [
                        SupportTicketStatus::Open->value,
                        SupportTicketStatus::WaitingAdmin->value,
                        SupportTicketStatus::WaitingUser->value,
                    ]);
            })
            ->latest('reported_at')
            ->first();

        if ($changeRequest === null || ! $changeRequest->supportTicket instanceof SupportTicket) {
            return;
        }

        $this->sendExternalReporterNotice($user, $changeRequest->old_email, $changeRequest->supportTicket);
    }

    private function sendExternalReporterNotice(User $user, string $email, SupportTicket $ticket): void
    {
        if (strtolower($email) === strtolower((string) $user->email)) {
            return;
        }

        $guestLink = $this->guestLinks->issueExternalAccessForTicket($ticket);

        Notification::route('mail', $email)->notify(
            new PublicUserSuspendedNotice(
                $user,
                route('support.thread.show', [
                    'ticket' => $ticket,
                    'token' => $guestLink->rawToken,
                ]),
            ),
        );
    }
}
