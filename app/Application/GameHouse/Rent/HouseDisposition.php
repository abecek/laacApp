<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use Illuminate\Database\QueryException;
use JsonException;
use Throwable;

interface HouseDisposition
{
    /**
     * Select the action after protection expires within the current house transaction.
     *
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If the disposition cannot be read or persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    public function queue(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId
    ): ?GameBridgeOperation;
}
