<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

final readonly class GameBanIdentity
{
    public function __construct(public string $accountId, public string $nickname, public string $email) {}

    /** Compare engine identity without retaining contact data in the moderation journal. */
    public function fingerprint(): string
    {
        return hash('sha256', serialize([
            $this->accountId, strtolower(trim($this->nickname)), strtolower(trim($this->email)),
        ]));
    }
}
