<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsGuildHouseTransferReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsHouseReaderInterface;
use PDOException;
use RuntimeException;
use stdClass;
use Throwable;

final class NekiroHouseReader implements TfsGuildHouseTransferReaderInterface, TfsHouseReaderInterface
{
    /**
     * @return list<array{revision: string, previous: string|null, owner: string|null, at: int, representative: bool}>
     *
     * @throws QueryException If the source journal cannot be read.
     */
    public function history(Connection $connection, string $houseId): array
    {
        if (! $connection->getSchemaBuilder()->hasTable('engine_house_ownership_events')) {
            return [];
        }
        $representative = $connection->table('engine_house_representative_transfers as transfer')
            ->select('transfer.ownership_revision')->whereColumn('transfer.ownership_revision', 'event.revision')
            ->whereColumn('transfer.house_id', 'event.house_id')->limit(1);
        $query = $connection->table('engine_house_ownership_events as event')->select('event.*')
            ->selectSub($representative, 'representative_revision');

        return $query->where('event.house_id', $houseId)->orderByDesc('event.revision')->limit(100)->get()
            ->map(static fn ($row): array => ['revision' => (string) $row->revision,
                'previous' => $row->previous_owner === null ? null : (string) $row->previous_owner,
                'owner' => $row->new_owner === null ? null : (string) $row->new_owner,
                'at' => (int) $row->recorded_at, 'representative' => $row->representative_revision !== null])
            ->all();
    }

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
        return $this->readRows($connection, $maximum);
    }

    /** @throws QueryException|RuntimeException|PDOException|Throwable If the transfer observations cannot be read. */
    public function readTransferred(Connection $connection, string $commandId, int $maximum): HouseSnapshotData
    {
        return $this->readRows($connection, $maximum, $commandId);
    }

    /** @throws QueryException|RuntimeException|PDOException|Throwable If source observations cannot be read. */
    private function readRows(Connection $connection, int $maximum, ?string $commandId = null): HouseSnapshotData
    {
        return $connection->transaction(function () use ($connection, $maximum, $commandId): HouseSnapshotData {
            $query = $connection->table('houses as house')->select('house.*')->orderBy('house.id');
            if ($commandId !== null) {
                $query->join('engine_house_representative_transfers as transfer', 'transfer.house_id', '=', 'house.id')
                    ->where('transfer.command_id', $commandId);
            }
            $hasTowns = $connection->getSchemaBuilder()->hasTable('towns');
            if ($hasTowns) {
                $query->leftJoin('towns as town', 'town.id', '=', 'house.town_id')->addSelect('town.name as town_name');
            }
            $schema = $connection->getSchemaBuilder();
            $hasRevisions = $schema->hasTable('engine_house_ownership_events');
            if ($hasRevisions) {
                $latestRevision = $connection->table('engine_house_ownership_events as event')->select('event.revision')
                    ->whereColumn('event.house_id', 'house.id')->orderByDesc('event.revision')->limit(1);
                $query->selectSub($latestRevision, 'ownership_revision');
            }
            $hasOwners = $schema->hasTable('engine_house_owners');
            if ($hasOwners) {
                $query->leftJoin('engine_house_owners as evidence', 'evidence.house_id', '=', 'house.id')
                    ->addSelect('evidence.primary_price', 'evidence.acquisition_price',
                        'evidence.guild_id', 'evidence.player_id as evidence_player');
                if ($hasRevisions) {
                    $query->addSelect('evidence.ownership_revision as evidence_revision', 'evidence.operation_id',
                        'evidence.acquired_at');
                }
                if ($schema->hasTable('engine_house_market_holds')) {
                    $query->leftJoin('guilds as source_guild', fn ($join) => $join
                        ->on('source_guild.id', '=', 'evidence.guild_id')
                        ->on('source_guild.creationdata', '<=', 'evidence.acquired_at'))
                        ->selectRaw('CASE WHEN EXISTS (SELECT 1 FROM engine_house_market_holds as market_hold '
                            .'WHERE market_hold.house_id=house.id AND market_hold.released_at IS NULL) '
                            .'OR (house.owner<>0 AND house.owner=evidence.player_id '
                            .'AND evidence.guild_id>0 AND source_guild.id IS NULL '
                            .'AND evidence.ownership_revision=(SELECT MAX(j.revision) '
                            .'FROM engine_house_ownership_events j WHERE j.house_id=house.id)) '
                            .'THEN 1 ELSE 0 END AS market_held');
                }
            }
            $records = $query->limit($maximum + 1)->get();
            if ($records->count() > $maximum) {
                throw new RuntimeException('Native house observation exceeds its safety bound.');
            }
            $houses = [];
            foreach ($records as $row) {
                $houses[] = $this->getHouseRecord($row);
            }

            return new HouseSnapshotData($houses);
        });
    }

    /**
     * Interpret native ownership and optional acquisition evidence for this profile.
     *
     * @return array{external_id: string, name: string, town_id: string, town_name: string|null,
     *     size: int, beds: int, rent: int, owner_kind: string, owner_id: string|null,
     *     representative_id: null, source_type: null, native_bid: int, native_bid_end: int, paid_until: int,
     *     warnings: int, first_purchase_price?: int|null, acquisition_price?: int|null,
     *     guild_external_id?: string|null, ownership_revision?: string, acquisition_operation_id?: string|null,
     *     market_held?: int}
     *
     * @throws RuntimeException If revision tracking is installed and the house has no revision.
     */
    private function getHouseRecord(stdClass $row): array
    {
        $record = [
            'external_id' => (string) $row->id,
            'name' => (string) $row->name,
            'town_id' => (string) $row->town_id,
            'town_name' => $row->town_name ?? null,
            'size' => (int) $row->size,
            'beds' => (int) $row->beds,
            'rent' => (int) $row->rent,
            'owner_kind' => 'character',
            'owner_id' => (string) $row->owner === '0' ? null : (string) $row->owner,
            'representative_id' => null,
            'source_type' => null,
            'native_bid' => (int) $row->bid,
            'native_bid_end' => (int) $row->bid_end,
            'paid_until' => (int) $row->paid,
            'warnings' => (int) $row->warnings,
        ];
        if (property_exists($row, 'evidence_player')) {
            $record = [...$record, ...$this->getPurchaseEvidence($row)];
        }
        if (property_exists($row, 'ownership_revision')) {
            if ($row->ownership_revision === null) {
                throw new RuntimeException('Native house is missing its installed ownership revision.');
            }
            $record['ownership_revision'] = (string) $row->ownership_revision;
        }
        if (property_exists($row, 'market_held')) {
            $record['market_held'] = (int) $row->market_held;
        }

        return $record;
    }

    /** Do not attribute old acquisition/guild evidence to a different owner installed outside LAAC.
     * @return array{first_purchase_price: int|null, acquisition_price: int|null, guild_external_id: string|null,
     *     acquisition_operation_id: string|null}
     */
    private function getPurchaseEvidence(stdClass $row): array
    {
        $sameOwner = (string) ($row->evidence_player ?? '') === (string) $row->owner
            && (! isset($row->ownership_revision)
                || (string) ($row->evidence_revision ?? '') === (string) $row->ownership_revision);

        $first = $row->primary_price === null ? null : (int) $row->primary_price;
        if (! $sameOwner) {
            return ['first_purchase_price' => $first, 'acquisition_price' => null, 'guild_external_id' => null,
                'acquisition_operation_id' => null];
        }

        return [
            'first_purchase_price' => $first,
            'acquisition_price' => $row->acquisition_price === null ? null : (int) $row->acquisition_price,
            'guild_external_id' => (int) $row->guild_id > 0 ? (string) $row->guild_id : null,
            'acquisition_operation_id' => $row->operation_id ?? null,
        ];
    }
}
