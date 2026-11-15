<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class PublicGuildWarCardData
{
    /**
     * @param  array{name: string, url: ?string, kills: int, deaths: int, ratio: string}  $one
     * @param  array{name: string, url: ?string, kills: int, deaths: int, ratio: string}  $two
     */
    public function __construct(
        public int $id,
        public string $state,
        public string $outcome,
        public array $one,
        public array $two,
        public int $startedAt,
        public int $endedAt,
        public ?int $fragLimit = null,
    ) {}
}
