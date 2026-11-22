<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameHouse\Contracts\HouseOwnershipHistoryReader;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameHouse\GameHouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Throwable;

final readonly class ReadHouseOwnershipHistory
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private HouseConfiguration $configuration,
        private ResolveActiveGameDriver $drivers,
    ) {}

    /**
     * @return list<array{revision: string, previous: string|null, owner: string|null, at: int, representative: bool}>
     *
     * @throws AuthorizationException If the viewer lacks scoped house access.
     * @throws QueryException If the ownership journal cannot be read.
     * @throws Throwable If the installed driver cannot initialize.
     */
    public function getRecent(GameHouse $house): array
    {
        $scope = $this->configuration->getScope();
        if (! $this->permissions->currentCan(AdminPermissionKey::GameHousesView)
            || $house->only(array_keys($scope)) !== $scope) {
            throw new AuthorizationException;
        }
        $driver = $this->drivers->resolve();

        return $driver instanceof HouseOwnershipHistoryReader
            ? $driver->readHouseOwnershipHistory($house->external_id) : [];
    }
}
