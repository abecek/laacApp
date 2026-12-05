<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use Illuminate\Database\Connection;
use RuntimeException;

readonly class TfsCharacterCreationStorage
{
    /** Check the source using the same account lock as the character insert. */
    public function isAccountBlocked(Connection $connection, string $accountId): bool
    {
        return $connection->table('account_bans')->where('account_id', $accountId)
            ->where(fn ($query) => $query->where('expires_at', 0)->orWhere('expires_at', '>=', now()->timestamp))
            ->exists();
    }

    /** Modern TFS persists the map's towns in SQL. */
    public function assertTown(Connection $connection, int $town): void
    {
        if (! $connection->table('towns')->where('id', $town)->exists()) {
            throw new RuntimeException('Configured starting town does not exist.');
        }
    }

    public function insert(Connection $connection, array $values): int
    {
        return $connection->table('players')->insertGetId($values);
    }

    /**
     * @param  list<string>  $playerFields
     * @return array<string, list<string>>
     */
    public function requiredColumns(array $playerFields): array
    {
        return [
            'accounts' => ['id', 'name', 'email'],
            'players' => [...$playerFields, 'id', 'name', 'account_id', 'group_id',
                'sex', 'town_id', 'posx', 'posy', 'posz', 'looktype'],
            'towns' => ['id'],
            'account_bans' => ['account_id', 'expires_at'],
            'player_items' => ['player_id', 'pid', 'sid', 'itemtype', 'count', 'attributes'],
        ];
    }
}
