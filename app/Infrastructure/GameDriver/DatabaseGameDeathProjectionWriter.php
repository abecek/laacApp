<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Data\GameSyncContextData;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

final readonly class DatabaseGameDeathProjectionWriter
{
    private const string STAGING = 'game_character_death_sync_staging_rows';

    public function __construct(private DatabaseManager $database) {}

    /**
     * Buffer only this run's data; no source identities are synthesized.
     *
     * @param  list<GameCharacterDeathData>  $deaths
     *
     * @throws QueryException When staging cannot be written.
     */
    public function stage(GameSyncContextData $context, array $deaths): void
    {
        $utc = new DateTimeZone('UTC');
        $rows = array_map(static fn (GameCharacterDeathData $death): array => [
            'sync_run_id' => $context->runId,
            'server_key' => $context->serverKey,
            'external_character_id' => $death->externalCharacterId,
            'died_at' => $death->diedAt->setTimezone($utc)->format('Y-m-d H:i:s'),
            'level_at_death' => $death->level,
            'killer_name' => $death->killerName,
            'killer_is_player' => $death->killerIsPlayer,
            'in_global_window' => $death->inGlobalWindow,
        ], $deaths);
        $this->connection()->table(self::STAGING)->insert($rows);
    }

    /**
     * Replace the source's history inside the caller's app transaction, including an empty successful snapshot.
     *
     * @throws QueryException When the projection cannot be replaced.
     */
    public function publish(GameSyncContextData $context): void
    {
        $connection = $this->connection();
        $connection->table('game_character_deaths')->where('server_key', $context->serverKey)->delete();
        $columns = [
            'server_key', 'external_character_id', 'died_at', 'level_at_death',
            'killer_name', 'killer_is_player', 'in_global_window',
        ];
        $connection->table('game_character_deaths')->insertUsing(
            [...$columns, 'last_sync_run_id'],
            $connection->table(self::STAGING)->select($columns)->addSelect('sync_run_id')
                ->where('sync_run_id', $context->runId)->where('server_key', $context->serverKey)->orderBy('id'),
        );
        $this->clear($context);
    }

    /** @throws QueryException When the run's staging rows cannot be deleted. */
    public function clear(GameSyncContextData $context): void
    {
        $this->connection()->table(self::STAGING)->where('sync_run_id', $context->runId)->delete();
    }

    private function connection(): Connection
    {
        return $this->database->connection('app');
    }
}
