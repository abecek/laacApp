<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameHouse\Data\HouseSnapshotData;
use RuntimeException;

final class ValidateHouseSnapshot
{
    /** Reject incomplete/malformed observations before any published row or missing marker is changed.
     *
     * @throws RuntimeException If profile identities, types, lengths or numeric values are invalid.
     */
    public function validate(HouseSnapshotData $snapshot, int $maximum): void
    {
        if (count($snapshot->houses) > $maximum) {
            throw new RuntimeException('House snapshot exceeds its safety bound.');
        }
        $seen = [];
        foreach ($snapshot->houses as $row) {
            $id = $row['external_id'];
            if (isset($seen[$id]) || ! $this->validMetadata($row)) {
                throw new RuntimeException('House snapshot contains invalid or duplicate identity/metadata.');
            }
            $this->validateValues($row);
            $seen[$id] = true;
        }
    }

    /** @param array<string, int|string|null> $row */
    private function validMetadata(array $row): bool
    {
        return preg_match('/^[1-9][0-9]{0,19}$/D', (string) $row['external_id'])
            && trim((string) $row['name']) !== '' && mb_strlen((string) $row['name']) <= 255
            && preg_match('/^(0|[1-9][0-9]{0,19})$/D', (string) $row['town_id'])
            && in_array($row['owner_kind'], ['character', 'guild'], true)
            && in_array($row['source_type'], [null, 'house', 'guild_house'], true)
            && mb_strlen((string) ($row['town_name'] ?? '')) <= 255;
    }

    /**
     * Reject impossible source identities and negative counters independently from text metadata validation.
     *
     * @param  array<string, int|string|null>  $row
     *
     * @throws RuntimeException If an ownership ID or source numeric value is invalid.
     */
    private function validateValues(array $row): void
    {
        foreach (['owner_id', 'representative_id', 'ownership_revision'] as $field) {
            if (isset($row[$field]) && ! preg_match('/^[1-9][0-9]{0,19}$/D', (string) $row[$field])) {
                throw new RuntimeException('House snapshot contains an invalid owner identity.');
            }
        }
        foreach (['size', 'beds', 'rent', 'native_bid', 'native_bid_end', 'paid_until', 'warnings'] as $field) {
            if ($row[$field] < 0) {
                throw new RuntimeException('House snapshot contains a negative source value.');
            }
        }
    }
}
