<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\Connection;
use RuntimeException;

final readonly class LegacyHouseReader
{
    public function __construct(private int $world, private bool $guildHalls) {}

    /** @return list<array{revision: string, previous: string|null, owner: string|null, at: int, representative: bool}> */
    public function history(Connection $connection, string $houseId): array
    {
        if (! $connection->getSchemaBuilder()->hasTable('laac_legacy_house_ownership_events')) {
            return [];
        }

        return $connection->table('laac_legacy_house_ownership_events')->where('world_id', $this->world)
            ->where('house_id', $houseId)->orderByDesc('revision')->limit(100)->get()
            ->map(static fn ($row): array => ['revision' => (string) $row->revision,
                'previous' => $row->previous_owner === null ? null : (string) $row->previous_owner,
                'owner' => $row->new_owner === null ? null : (string) $row->new_owner,
                'at' => (int) $row->recorded_at, 'representative' => (bool) $row->representative])->all();
    }

    /** Read ownership and the optional current auction in one statement, keyed by both house and world. */
    public function read(Connection $connection, int $maximum, ?string $transferCommand = null): HouseSnapshotData
    {
        $query = $connection->table('houses as h')
            ->leftJoin('house_auctions as a', fn ($join) => $join->on('a.house_id', '=', 'h.id')
                ->on('a.world_id', '=', 'h.world_id'))
            ->where('h.world_id', $this->world)->orderBy('h.id')
            ->select(['h.id', 'h.name', 'h.town', 'h.size', 'h.beds', 'h.rent',
                'h.owner', 'h.guild', 'h.paid', 'h.warnings', 'a.bid', 'a.endtime']);
        if ($transferCommand !== null) {
            $query->join('laac_legacy_house_ownership_events as t', fn ($join) => $join
                ->on('t.world_id', '=', 'h.world_id')->on('t.house_id', '=', 'h.id'))
                ->where('t.command_ref', $transferCommand)->where('t.representative', true);
        }
        if ($this->guildHalls) {
            $query->addSelect(['leader_id' => $connection->table('guilds as g')->select('g.ownerid')
                ->whereColumn('g.id', 'h.owner')->whereColumn('g.world_id', 'h.world_id')->where('h.guild', '<>', 0)]);
        }
        if ($connection->getSchemaBuilder()->hasTable('laac_legacy_house_ownership_events')) {
            $query->addSelect(['revision' => $connection->table('laac_legacy_house_ownership_events as j')
                ->selectRaw('MAX(j.revision)')->whereColumn('j.world_id', 'h.world_id')->whereColumn('j.house_id', 'h.id')]);
        }
        if ($connection->getSchemaBuilder()->hasTable('laac_legacy_house_purchases')) {
            $query->leftJoin('laac_legacy_house_purchases as purchase', fn ($join) => $join
                ->on('purchase.house_id', '=', 'h.id')->on('purchase.world_id', '=', 'h.world_id'))
                ->addSelect(['purchase.primary_price', 'purchase.acquisition_price', 'purchase.acquisition_id'])
                ->selectRaw('CASE WHEN purchase.owner_id=h.owner AND h.owner<>0 AND NOT EXISTS
                    (SELECT 1 FROM laac_legacy_house_ownership_events e WHERE e.world_id=h.world_id
                    AND e.house_id=h.id AND e.revision>purchase.revision AND e.representative=0)
                    THEN 1 ELSE 0 END AS same_acquisition')
                ->selectRaw("EXISTS (SELECT 1 FROM laac_legacy_house_operations o WHERE o.world_id=h.world_id
                    AND o.house_id=h.id AND o.state='executing') AS market_held");
        }
        $rows = $query->limit($maximum + 1)->get();
        if ($rows->count() > $maximum) {
            throw new RuntimeException('House source exceeds its configured snapshot bound.');
        }

        return new HouseSnapshotData($rows->map($this->house(...))->all());
    }

    /** @return array<string, mixed> */
    private function house(object $row): array
    {
        $guildHouse = $this->guildHalls && (bool) $row->guild;

        return [
            'external_id' => (string) $row->id,
            'name' => (string) $row->name,
            'town_id' => (string) $row->town,
            'town_name' => null,
            'size' => (int) $row->size,
            'beds' => (int) $row->beds,
            'rent' => (int) $row->rent,
            ...$this->ownership($row, $guildHouse),
            ...$this->purchaseEvidence($row),
            'representative_id' => isset($row->leader_id) ? (string) $row->leader_id : null,
            'source_type' => $guildHouse ? 'guild_house' : null,
            'native_bid' => (int) $row->bid,
            'native_bid_end' => (int) $row->endtime,
            'ownership_revision' => isset($row->revision) ? (string) $row->revision : null,
            'paid_until' => (int) $row->paid,
            'warnings' => (int) $row->warnings,
        ];
    }

    /** @return array<string, string|null> */
    private function ownership(object $row, bool $guildHouse): array
    {
        // LAAC market contracts identify a guild purchaser by its current representative and permanent guild ID.
        $marketGuild = $guildHouse && (bool) ($row->same_acquisition ?? false);
        $owner = $marketGuild ? ($row->leader_id ?? null) : $row->owner;

        return [
            'owner_kind' => $guildHouse && ! $marketGuild ? 'guild' : 'character',
            'owner_id' => (int) $owner > 0 ? (string) $owner : null,
            'guild_external_id' => $marketGuild ? (string) $row->owner : null,
        ];
    }

    /** @return array<string, int|string|null> */
    private function purchaseEvidence(object $row): array
    {
        $current = (bool) ($row->same_acquisition ?? false);

        return [
            'first_purchase_price' => isset($row->primary_price) ? (int) $row->primary_price : null,
            'acquisition_price' => $current ? (int) $row->acquisition_price : null,
            'acquisition_operation_id' => $current ? (string) $row->acquisition_id : null,
            'market_held' => (int) ($row->market_held ?? 0),
        ];
    }
}
