<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

use App\Domain\GameAccount\GameAccountLinkStatus;
use Carbon\CarbonImmutable;

final readonly class GameAccountDashboardData
{
    /** @param list<OwnedGameCharacterData> $characters */
    public function __construct(
        public ?GameAccountLinkStatus $status,
        public array $characters = [],
        public ?CarbonImmutable $lastCharacterSyncAt = null,
        public int $characterCount = 0,
        public int $maximumCharacters = 10,
        public ?bool $hasActivePremium = null,
    ) {}
}
