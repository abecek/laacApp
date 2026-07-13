<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketDuplicateLink;
use Illuminate\Validation\ValidationException;

class LinkSupportTicketDuplicate
{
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

        return SupportTicketDuplicateLink::query()->firstOrCreate(
            [
                'support_ticket_id' => $firstTicketId,
                'duplicate_support_ticket_id' => $secondTicketId,
            ],
            [
                'created_by_admin_user_id' => $actor->getKey(),
            ],
        );
    }

    /**
     * Remove an existing duplicate link if it exists.
     */
    public function unlink(SupportTicket $ticket, int $duplicateTicketId): void
    {
        [$firstTicketId, $secondTicketId] = $this->normalizedPair((int) $ticket->getKey(), $duplicateTicketId);

        SupportTicketDuplicateLink::query()
            ->where('support_ticket_id', $firstTicketId)
            ->where('duplicate_support_ticket_id', $secondTicketId)
            ->delete();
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
}
