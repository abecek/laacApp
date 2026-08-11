<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountReconstructionStatus: string
{
    /** Observed by an enumeration sweep but not classified yet; never enqueued for delivery. */
    case Imported = 'imported';

    case Ready = 'ready';
    case Conflict = 'conflict';
    case NoContact = 'no_contact';
    case Excluded = 'excluded';
    case LinkSent = 'link_sent';
    /** A completion request owns the record while the cross-database operation is in flight. */
    case Completing = 'completing';
    case Expired = 'expired';
    case Completed = 'completed';
    case Revoked = 'revoked';

    /**
     * Decide whether the record has reached a state a later import must never reopen.
     *
     * A reconstructed account must not be offered again, and an operator revocation must survive every
     * subsequent sweep.
     */
    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Revoked;
    }

    /** Decide whether the bounded send queue may issue a link for the record. */
    public function isDeliverable(): bool
    {
        return $this === self::Ready || $this === self::Expired;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
