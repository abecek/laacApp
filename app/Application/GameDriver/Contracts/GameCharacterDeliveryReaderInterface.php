<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterDeliveryData;
use RuntimeException;

interface GameCharacterDeliveryReaderInterface
{
    /**
     * Read the current home town of an active character on the given game account.
     *
     * @throws RuntimeException When the source cannot be read.
     */
    public function readCharacterDelivery(string $accountId, string $characterId): ?GameCharacterDeliveryData;
}
