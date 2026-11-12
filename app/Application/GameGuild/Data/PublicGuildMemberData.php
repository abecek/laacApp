<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class PublicGuildMemberData
{
    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") Projection flags carry data, not behavior switches. */
    public function __construct(
        public string $name,
        public int $level,
        public ?string $vocation,
        public string $rank,
        public string $title,
        public ?string $publicUrl = null,
        public ?bool $online = null,
        public bool $banned = false,
    ) {}
}
