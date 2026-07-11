<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

use App\Models\Support\SupportTicketGuestAccessToken;
use DateTimeInterface;

final readonly class SupportGuestThreadAccessLinkData
{
    public function __construct(
        public SupportTicketGuestAccessToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
