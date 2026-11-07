<?php

declare(strict_types=1);

namespace App\Application\GameBan\Data;

final readonly class AccountGameBanData
{
    /**
     * Private moderation details; never use this DTO in a public character response.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function __construct(
        public ?string $reason,
        public ?string $moderatorName,
        public ?string $bannedAt,
        public ?string $expiresAt,
        public bool $permanent,
        public bool $verificationOverdue,
        public ?string $observedAt,
    ) {}
}
