<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
