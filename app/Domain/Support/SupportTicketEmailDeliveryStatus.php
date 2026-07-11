<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketEmailDeliveryStatus: string
{
    case Sent = 'sent';
    case SendingFailed = 'sending_failed';
    case EmailSkipped = 'email_skipped';
    case NotSent = 'not_sent';
}
