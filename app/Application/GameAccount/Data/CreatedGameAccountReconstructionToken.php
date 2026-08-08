<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

use App\Models\GameAccount\GameAccountReconstructionToken;
use DateTimeInterface;

final readonly class CreatedGameAccountReconstructionToken
{
    /**
     * Carry the raw token only as far as the notification that mails it.
     *
     * The persisted row holds a digest, so this value is the single opportunity to build the link.
     */
    public function __construct(
        public GameAccountReconstructionToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
