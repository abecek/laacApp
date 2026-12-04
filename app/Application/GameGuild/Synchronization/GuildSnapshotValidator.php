<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Synchronization;

use App\Application\GameGuild\Data\GameGuildSnapshotData;
use RuntimeException;

final class GuildSnapshotValidator
{
    private const array FIELDS = [
        'guilds' => ['name', 'leader_id', 'creationdata'],
        'ranks' => ['guild_id', 'name', 'level'],
        'memberships' => ['guild_id', 'character_id', 'rank_id', 'nick'],
        'invites' => ['guild_id', 'character_id'],
        'wars' => ['guild_one_id', 'guild_two_id', 'name1', 'name2', 'status', 'started', 'ended'],
        'kills' => ['guild_id', 'target_guild_id', 'war_id', 'killer', 'target', 'occurred_at'],
    ];

    /**
     * Reject partial, duplicate or malformed snapshots before touching local projections.
     *
     * @throws RuntimeException If the reader does not provide the complete declared normalized dataset.
     */
    public function validate(GameGuildSnapshotData $snapshot, string $dataset, int $maximum): void
    {
        $expected = $dataset === 'guilds' ? ['guilds', 'ranks', 'memberships', 'invites'] : ['wars', 'kills'];
        if (array_keys($snapshot->datasets) !== $expected) {
            throw new RuntimeException('Incomplete guild snapshot.');
        }
        foreach ($snapshot->datasets as $kind => $rows) {
            if (count($rows) > $maximum) {
                throw new RuntimeException('Guild snapshot exceeds the configured row bound.');
            }
            $seen = [];
            foreach ($rows as $row) {
                $this->row($kind, $row);
                if (isset($seen[$row['external_id']])) {
                    throw new RuntimeException('Duplicate guild source identity.');
                }
                $seen[$row['external_id']] = true;
            }
        }
        $this->references($snapshot, $dataset);
    }

    /**
     * @param  array<string, int|string|null>  $row
     *
     * @throws RuntimeException If normalized scalar fields fail the contract.
     */
    private function row(string $kind, array $row): void
    {
        if (isset($row['description'])
            && (! is_string($row['description']) || mb_strlen($row['description']) > 5000)) {
            throw new RuntimeException('Invalid optional guild description.');
        }
        foreach (['external_id', ...self::FIELDS[$kind]] as $field) {
            if (! array_key_exists($field, $row) || ! is_scalar($row[$field]) || strlen((string) $row[$field]) > 255) {
                throw new RuntimeException('Invalid normalized guild source field.');
            }
            if (str_ends_with($field, '_id')) {
                $this->identifier($kind, $field, $row[$field]);
            }
        }
        $this->numbers($row);
    }

    /** @throws RuntimeException If a normalized identity is empty, ambiguous or out of its declared format. */
    private function identifier(string $kind, string $field, mixed $value): void
    {
        $pattern = $kind === 'invites' && $field === 'external_id'
            ? '/^[1-9][0-9]{0,19}:[1-9][0-9]{0,19}$/D' : '/^[1-9][0-9]{0,19}$/D';
        if (! is_string($value) || ! preg_match($pattern, $value)) {
            throw new RuntimeException('Invalid guild source identifier.');
        }
    }

    /**
     * @param  array<string, int|string|null>  $row
     *
     * @throws RuntimeException If source dates or levels are not non-negative representable integers.
     */
    private function numbers(array $row): void
    {
        foreach (['creationdata', 'level', 'started', 'ended', 'occurred_at', 'status'] as $field) {
            if (isset($row[$field]) && filter_var($row[$field], FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0]]) === false) {
                throw new RuntimeException('Invalid guild source number.');
            }
        }
    }

    /** @throws RuntimeException If source relationships would publish incoherent membership or war scores. */
    private function references(GameGuildSnapshotData $snapshot, string $dataset): void
    {
        $rows = $snapshot->datasets;
        if ($dataset === 'guilds') {
            $guilds = array_column($rows['guilds'], null, 'external_id');
            $ranks = array_column($rows['ranks'], null, 'external_id');
            foreach ([...$rows['ranks'], ...$rows['memberships'], ...$rows['invites']] as $row) {
                if (! isset($guilds[$row['guild_id']])) {
                    throw new RuntimeException('Guild child references a missing source guild.');
                }
                if (isset($row['rank_id']) && ($ranks[$row['rank_id']]['guild_id'] ?? null) !== $row['guild_id']) {
                    throw new RuntimeException('Membership references another guild rank.');
                }
            }

            return;
        }
        $wars = array_column($rows['wars'], null, 'external_id');
        foreach ($rows['kills'] as $kill) {
            $war = $wars[$kill['war_id']] ?? null;
            if ($war === null || ! in_array([$kill['guild_id'], $kill['target_guild_id']], [
                [$war['guild_one_id'], $war['guild_two_id']], [$war['guild_two_id'], $war['guild_one_id']],
            ], true)) {
                throw new RuntimeException('War kill does not match the recorded participants.');
            }
        }
    }
}
