<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

final readonly class GameBanRecord
{
    public function __construct(
        public string $accountId,
        public string $reason,
        public int $bannedAt,
        public int $expiresAt,
        public string $moderatorId,
        public ?string $moderatorName = null,
    ) {}

    /** Follow Nekiro's inclusive expiry boundary; zero is permanent. */
    public function isActiveAt(int $timestamp): bool
    {
        return $this->expiresAt === 0 || $this->expiresAt >= $timestamp;
    }

    /** Include every source field so a concurrent change cannot be mistaken for our operation. */
    public function fingerprint(): string
    {
        return hash('sha256', serialize([
            $this->accountId, $this->reason, $this->bannedAt, $this->expiresAt, $this->moderatorId,
        ]));
    }
}
