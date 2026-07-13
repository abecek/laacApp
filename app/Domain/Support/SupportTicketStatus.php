<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case WaitingAdmin = 'waiting_admin';
    case WaitingUser = 'waiting_user';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
    case Duplicated = 'duplicated';
    case Closed = 'closed';

    public function closesThread(): bool
    {
        return in_array(
            $this,
            [self::Rejected, self::Duplicated, self::Closed],
            true,
        );
    }

    public function blocksReplies(): bool
    {
        return in_array($this, [self::Rejected, self::Duplicated, self::Closed], true);
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Open, self::WaitingAdmin, self::WaitingUser], true);
    }

    public function sendsStatusChangedNotification(): bool
    {
        return in_array($this, [self::Resolved, self::Closed], true);
    }
}
