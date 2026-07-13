<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketDuplicateLink;
use Illuminate\Validation\ValidationException;

class LinkSupportTicketDuplicate
{
    public function __construct(
        private readonly RecordAdminUserActivity $activityRecorder,
    ) {}

    /**
     * Link two support tickets as duplicates using a normalized, symmetric pair.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function link(AdminUser $actor, SupportTicket $ticket, int $duplicateTicketId): SupportTicketDuplicateLink
    {
        if ((int) $ticket->getKey() === $duplicateTicketId) {
            throw ValidationException::withMessages([
                'duplicate_ticket_id' => 'A support ticket cannot be linked to itself.',
            ]);
        }

        $duplicateTicket = SupportTicket::query()->find($duplicateTicketId);

        if (! $duplicateTicket instanceof SupportTicket) {
            throw ValidationException::withMessages([
                'duplicate_ticket_id' => 'Selected support ticket does not exist.',
            ]);
        }

        [$firstTicketId, $secondTicketId] = $this->normalizedPair((int) $ticket->getKey(), $duplicateTicketId);

        $link = SupportTicketDuplicateLink::query()->firstOrCreate(
            [
                'support_ticket_id' => $firstTicketId,
                'duplicate_support_ticket_id' => $secondTicketId,
            ],
            [
                'created_by_admin_user_id' => $actor->getKey(),
            ],
        );

        $this->recordActivity(
            $actor,
            $ticket,
            $duplicateTicketId,
            AdminUserActivityType::SupportTicketDuplicateLinked,
        );

        return $link;
    }

    /**
     * Remove an existing duplicate link if it exists.
     */
    public function unlink(AdminUser $actor, SupportTicket $ticket, int $duplicateTicketId): void
    {
        [$firstTicketId, $secondTicketId] = $this->normalizedPair((int) $ticket->getKey(), $duplicateTicketId);

        $deletedRows = SupportTicketDuplicateLink::query()
            ->where('support_ticket_id', $firstTicketId)
            ->where('duplicate_support_ticket_id', $secondTicketId)
            ->delete();

        if ($deletedRows > 0) {
            $this->recordActivity(
                $actor,
                $ticket,
                $duplicateTicketId,
                AdminUserActivityType::SupportTicketDuplicateUnlinked,
            );
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function normalizedPair(int $firstTicketId, int $secondTicketId): array
    {
        return $firstTicketId < $secondTicketId
            ? [$firstTicketId, $secondTicketId]
            : [$secondTicketId, $firstTicketId];
    }

    private function recordActivity(
        AdminUser $actor,
        SupportTicket $ticket,
        int $duplicateTicketId,
        AdminUserActivityType $activityType,
    ): void {
        [$firstTicketId, $secondTicketId] = $this->normalizedPair((int) $ticket->getKey(), $duplicateTicketId);

        $this->activityRecorder->record(
            $actor,
            $activityType,
            'support_ticket',
            $ticket->getKey(),
            [
                'support_ticket_id' => $ticket->getKey(),
                'duplicate_support_ticket_id' => $duplicateTicketId,
                'normalized_support_ticket_id' => $firstTicketId,
                'normalized_duplicate_support_ticket_id' => $secondTicketId,
            ],
        );
    }
}
