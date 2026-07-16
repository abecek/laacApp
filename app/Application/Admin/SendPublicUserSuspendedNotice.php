<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Admin\Notifications\PublicUserSuspendedNotice;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Auth\UserRecoveryKeyEmailChange;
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

            $emailChange = $this->latestOpenRecoveryKeyEmailChangeReport($user);

            if ($emailChange === null || ! $emailChange->supportTicket instanceof SupportTicket) {
                return;
            }

            if (strtolower($emailChange->old_email) === strtolower((string) $user->email)) {
                return;
            }

            $guestLink = $this->guestLinks->issueExternalAccessForTicket($emailChange->supportTicket);

            Notification::route('mail', $emailChange->old_email)->notify(
                new PublicUserSuspendedNotice(
                    $user,
                    route('support.thread.show', [
                        'ticket' => $emailChange->supportTicket,
                        'token' => $guestLink->rawToken,
                    ]),
                ),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function latestOpenRecoveryKeyEmailChangeReport(User $user): ?UserRecoveryKeyEmailChange
    {
        /** @var UserRecoveryKeyEmailChange|null $emailChange */
        $emailChange = UserRecoveryKeyEmailChange::query()
            ->with('supportTicket')
            ->where('user_id', $user->getKey())
            ->whereNotNull('support_ticket_id')
            ->whereHas('supportTicket', function ($query): void {
                $query
                    ->where('category', SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity->value)
                    ->where('public_access_mode', SupportTicketPublicAccessMode::ExternalSecurityReporter->value)
                    ->whereIn('status', [
                        SupportTicketStatus::Open->value,
                        SupportTicketStatus::WaitingAdmin->value,
                        SupportTicketStatus::WaitingUser->value,
                    ]);
            })
            ->latest('reported_at')
            ->latest('changed_at')
            ->first();

        return $emailChange;
    }
}
