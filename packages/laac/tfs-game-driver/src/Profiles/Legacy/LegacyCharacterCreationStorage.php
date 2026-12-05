<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Laac\TfsGameDriver\TfsCharacterCreationStorage;
use RuntimeException;

final readonly class LegacyCharacterCreationStorage extends TfsCharacterCreationStorage
{
    public const MILLISECONDS_PER_MINUTE = 60000;

    public function __construct(private int $world) {}

    public function isAccountBlocked(Connection $connection, string $accountId): bool
    {
        return $accountId === '1' || ! $connection->table('accounts')->where('id', $accountId)
            ->where('group_id', 1)->where('blocked', 0)->exists()
            || $connection->table('bans')->where('type', 3)->where('value', $accountId)->where('active', 1)
                ->where(fn ($ban) => $ban->where('expires', '<=', 0)->orWhere('expires', '>', time()))->exists();
    }

    /** Legacy towns live in the map. The operator supplies its town ID and spawn in the starter template. */
    public function assertTown(Connection $connection, int $town): void
    {
        if ($town < 1) {
            throw new RuntimeException('A positive map town ID is required.');
        }
    }

    /** The engine stores stamina in milliseconds and seven independent skill rows per character. */
    public function insert(Connection $connection, array $values): int
    {
        $skills = [];
        foreach (LegacyBulkReader::SKILLS as $index => $skill) {
            $name = 'skill_'.$skill;
            $tries = $values[$name.'_tries'];
            if ((int) $tries > 4294967295) {
                throw new RuntimeException('Starter skill tries exceed the TFS 0.4 unsigned integer range.');
            }
            $skills[] = ['skillid' => $index, 'value' => $values[$name], 'count' => $tries];
            unset($values[$name], $values[$name.'_tries']);
        }
        $values['world_id'] = $this->world;
        $values['conditions'] = '';
        $values['stamina'] *= self::MILLISECONDS_PER_MINUTE;
        $id = parent::insert($connection, $values);
        foreach ($skills as &$row) {
            $row['player_id'] = $id;
        }
        unset($row);
        $connection->table('player_skills')->upsert($skills, ['player_id', 'skillid'], ['value', 'count']);

        return $id;
    }

    public function requiredColumns(array $playerFields): array
    {
        $required = parent::requiredColumns(array_values(array_filter($playerFields,
            static fn (string $field): bool => ! str_starts_with($field, 'skill_'))));
        unset($required['towns'], $required['account_bans']);
        $required['accounts'] = [...$required['accounts'], 'group_id', 'blocked'];
        $required['players'] = [...$required['players'], 'world_id', 'conditions', 'deleted'];
        $required['bans'] = ['type', 'value', 'active', 'expires'];
        $required['player_skills'] = ['player_id', 'skillid', 'value', 'count'];

        return $required;
    }
}
