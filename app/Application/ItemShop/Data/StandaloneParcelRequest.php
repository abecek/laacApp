<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Data;

/** Immutable contents and recipient accepted at checkout, shared with the selected game driver. */
final readonly class StandaloneParcelRequest
{
    public function __construct(
        public string $orderId,
        public string $serverKey,
        public string $accountId,
        public string $characterId,
        public int $townId,
        public int $itemId,
        public int $units,
        public ?int $actionId,
    ) {}
}
