<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case InReview = 'in_review';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
