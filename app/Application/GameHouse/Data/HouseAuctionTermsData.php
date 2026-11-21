<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Data;

/**
 * Immutable auction terms: configuration changes must never alter an existing financial agreement.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") An immutable transport snapshot has explicit, auditable fields.
 */
final readonly class HouseAuctionTermsData
{
    public function __construct(
        public int $pricePerSqm,
        public int $minimumPrice,
        public int $durationSeconds,
        public int $minimumLevel,
        public bool $premiumRequired,
        public int $bidIncrement,
        public int $antiSnipingSeconds,
        public int $extensionCapSeconds,
        public int $maximumPerCharacter,
        public int $maximumPerAccount,
        public bool $guildSharedLimit,
        public int $maximumGuildChar,
        public int $maximumGuildAccount,
    ) {}
}
