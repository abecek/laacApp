<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case WaitingAdmin = 'waiting_admin';
    case WaitingUser = 'waiting_user';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
