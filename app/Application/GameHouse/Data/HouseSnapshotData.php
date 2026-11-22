<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Data;

final readonly class HouseSnapshotData
{
    /**
     * Ownership interpretation belongs to the profile, not an operator's global ID reinterpretation switch.
     *
     * @param list<array{external_id: string, name: string, town_id: string, town_name: string|null,
     *     size: int, beds: int, rent: int, owner_kind: string, owner_id: string|null,
     *     representative_id: string|null, source_type: string|null, native_bid: int,
     *     native_bid_end: int, paid_until: int, warnings: int, first_purchase_price?: int|null,
     *     acquisition_price?: int|null, guild_external_id?: string|null, ownership_revision?: string|null,
     *     acquisition_operation_id?: string|null, market_held?: int}> $houses
     */
    public function __construct(public array $houses) {}
}
