<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameGuild\Data\GameGuildSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsGuildReaderInterface;
use PDOException;
use RuntimeException;
use Throwable;

final class NekiroGuildReader implements TfsGuildReaderInterface
{
    /**
     * Keep engine column names here; omit private MOTD, balances, IPs and unvalidated logo blobs.
     *
     * @throws QueryException If the source snapshot cannot be read consistently.
     * @throws RuntimeException If the requested dataset is unknown or exceeds its safety bound.
     * @throws PDOException If the snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a snapshot transaction lifecycle listener propagates another failure.
     */
    public function read(Connection $connection, string $dataset, int $limit): GameGuildSnapshotData
    {
        $definitions = match ($dataset) {
            'guilds' => [
                'guilds' => ['guilds', ['id as external_id', 'name', 'ownerid as leader_id', 'creationdata']],
                'ranks' => ['guild_ranks', ['id as external_id', 'guild_id', 'name', 'level']],
                'memberships' => ['guild_membership', ['player_id as external_id', 'player_id as character_id',
                    'guild_id', 'rank_id', 'nick']],
                'invites' => ['guild_invites', ['player_id as character_id', 'guild_id']],
            ],
            'guild_wars' => [
                'wars' => ['guild_wars', ['id as external_id', 'guild1 as guild_one_id', 'guild2 as guild_two_id',
                    'name1', 'name2', 'status', 'started', 'ended']],
                'kills' => ['guildwar_kills', ['id as external_id', 'killerguild as guild_id',
                    'targetguild as target_guild_id', 'warid as war_id', 'killer', 'target', 'time as occurred_at']],
            ],
            default => throw new RuntimeException('Unknown guild dataset.'),
        };

        return $connection->transaction(function () use ($connection, $definitions, $limit): GameGuildSnapshotData {
            $datasets = [];
            foreach ($definitions as $key => [$table, $columns]) {
                $rows = $this->query($connection, $key, $table, $columns)->limit($limit + 1)->get();
                if ($rows->count() > $limit) {
                    throw new RuntimeException('Guild source exceeds its configured snapshot bound.');
                }
                $datasets[$key] = [];
                foreach ($rows as $record) {
                    $row = (array) $record;
                    foreach ($row as $name => $value) {
                        if (str_ends_with($name, '_id')) {
                            $row[$name] = (string) $value;
                        }
                    }
                    if ($key === 'invites') {
                        $row['external_id'] = $row['character_id'].':'.$row['guild_id'];
                    }
                    $datasets[$key][] = $row;
                }
            }

            return new GameGuildSnapshotData($datasets);
        });
    }

    /**
     * Optional bridge evidence enriches a standard TFS read without requiring the bridge for read-only installs.
     *
     * @param  list<string>  $columns
     *
     * @throws QueryException If optional schema metadata cannot be inspected.
     */
    private function query(Connection $connection, string $key, string $table, array $columns): Builder
    {
        if ($key === 'guilds' && $connection->getSchemaBuilder()->hasColumn($table, 'description')) {
            $columns[] = 'description';
        }
        $query = $connection->table($table)->select($columns);
        if ($key === 'wars' && $connection->getSchemaBuilder()->hasTable('laac_bridge_wars')) {
            $query->addSelect(['terminal_receipt' => $connection->table('laac_bridge_wars')
                ->select('terminal_receipt')->whereColumn('war_id', 'guild_wars.id')]);
        }

        return $query;
    }
}
