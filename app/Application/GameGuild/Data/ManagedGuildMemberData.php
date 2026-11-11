<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class ManagedGuildMemberData
{
    /** @param list<string> $actions */
    public function __construct(
        public int $id,
        public string $name,
        public string $rank,
        public string $vocation,
        public int $level,
        public array $actions,
        public bool $processing,
        public ?string $result,
        public bool $ownLeader,
    ) {}
}
