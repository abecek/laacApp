<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

final readonly class GameBanHistoryRecord
{
    public function __construct(public string $sourceId, public GameBanRecord $ban, public int $endedAt) {}

    /** Source IDs can be reused after rollback; moderator display names are mutable and excluded. */
    public function fingerprint(): string
    {
        return hash('sha256', serialize([
            $this->ban->accountId, $this->ban->bannedAt, $this->ban->reason, $this->ban->moderatorId,
        ]));
    }
}
