<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsHouseReaderInterface;
use PDOException;
use RuntimeException;
use Throwable;

final class NekiroHouseReader implements TfsHouseReaderInterface
{
    /**
     * Native map saves populate houses; XML is not a runtime integration dependency.
     *
     * @throws QueryException If the native house schema cannot be read.
     * @throws RuntimeException If the full catalog exceeds its configured bound.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If the source transaction lifecycle propagates another failure.
     */
    public function read(Connection $connection, int $maximum): HouseSnapshotData
    {
        return $connection->transaction(function () use ($connection, $maximum): HouseSnapshotData {
            $query = $connection->table('houses as house')->select('house.*')->orderBy('house.id');
            $hasTowns = $connection->getSchemaBuilder()->hasTable('towns');
            if ($hasTowns) {
                $query->leftJoin('towns as town', 'town.id', '=', 'house.town_id')->addSelect('town.name as town_name');
            }
            $records = $query->limit($maximum + 1)->get();
            if ($records->count() > $maximum) {
                throw new RuntimeException('Native house catalog exceeds its safety bound.');
            }
            $houses = [];
            foreach ($records as $row) {
                $houses[] = ['external_id' => (string) $row->id, 'name' => (string) $row->name,
                    'town_id' => (string) $row->town_id, 'town_name' => $row->town_name ?? null,
                    'size' => (int) $row->size, 'beds' => (int) $row->beds, 'rent' => (int) $row->rent,
                    'owner_kind' => 'character',
                    'owner_id' => (string) $row->owner === '0' ? null : (string) $row->owner,
                    'representative_id' => null, 'source_type' => null, 'native_bid' => (int) $row->bid,
                    'native_bid_end' => (int) $row->bid_end, 'paid_until' => (int) $row->paid,
                    'warnings' => (int) $row->warnings];
            }

            return new HouseSnapshotData($houses);
        });
    }
}
