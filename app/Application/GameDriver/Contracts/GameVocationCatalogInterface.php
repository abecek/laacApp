<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameVocationData;

interface GameVocationCatalogInterface
{
    /**
     * List the profile's public vocation mappings without querying the game database.
     *
     * @return list<GameVocationData>
     */
    public function vocationCatalog(): array;
}
