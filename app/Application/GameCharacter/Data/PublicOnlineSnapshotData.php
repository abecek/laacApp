<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class PublicOnlineSnapshotData
{
    /** @param LengthAwarePaginator<int, PublicOnlineCharacterData> $characters */
    public function __construct(
        public LengthAwarePaginator $characters,
        public ?CarbonImmutable $observedAt,
        public bool $stale,
    ) {}
}
