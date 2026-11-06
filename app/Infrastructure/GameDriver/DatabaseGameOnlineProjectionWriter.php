<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Data\GameOnlineCharacterData;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

final readonly class DatabaseGameOnlineProjectionWriter implements GameOnlineProjectionWriterInterface
{
    private const string STAGING = 'game_online_sync_staging_rows';

    public function __construct(private DatabaseManager $database) {}

    /** Clear only this run's unpublished workspace. */
    public function beginSnapshot(GameSyncContextData $context): void
    {
        $this->assertContext($context);
        $this->abortSnapshot($context);
    }

    public function writeSnapshotBatch(GameSyncContextData $context, array $characters): GameProjectionBatchResultData
    {
        $this->assertContext($context);
        $created = $updated = 0;
        $rows = [];
        $ids = array_map(static function (GameOnlineCharacterData $item): string {
            return $item->character->externalCharacterId;
        }, $characters);
        $existing = $this->connection()->table('game_online_characters')
            ->where('server_key', $context->serverKey)->whereIn('external_character_id', $ids)
            ->pluck('external_character_id')->all();
        $existing = array_fill_keys($existing, true);

        foreach ($characters as $item) {
            $id = $item->character->externalCharacterId;
            $created += isset($existing[$id]) ? 0 : 1;
            $updated += isset($existing[$id]) ? 1 : 0;
            $rows[] = [
                'sync_run_id' => $context->runId,
                'server_key' => $context->serverKey,
                'external_character_id' => $id,
                'observed_at' => $item->observedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'visible' => $item->character->visible,
                'privileged' => $item->character->privileged,
            ];
        }

        if ($rows !== []) {
            $this->connection()->table(self::STAGING)->insert($rows);
        }

        return new GameProjectionBatchResultData($created, $updated);
    }

    /** Called inside the orchestrator's app transaction, together with checkpoint and run completion. */
    public function publishSnapshot(GameSyncContextData $context): int
    {
        $this->assertContext($context);
        $connection = $this->connection();

        if ($connection->transactionLevel() === 0) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ProjectionFailed, 'Online publication requires an app transaction.',
            );
        }

        $missing = $connection->table('game_online_characters')->where('server_key', $context->serverKey)
            ->whereNotIn('external_character_id', $connection->table(self::STAGING)
                ->select('external_character_id')->where('sync_run_id', $context->runId))->count();
        $connection->table('game_online_characters')->where('server_key', $context->serverKey)->delete();
        $columns = ['server_key', 'external_character_id', 'observed_at', 'visible', 'privileged'];
        $connection->table('game_online_characters')->insertUsing(
            [...$columns, 'last_sync_run_id'],
            $connection->table(self::STAGING)->select($columns)->selectRaw('sync_run_id')
                ->where('sync_run_id', $context->runId)->where('server_key', $context->serverKey),
        );
        $this->abortSnapshot($context);

        return $missing;
    }

    public function abortSnapshot(GameSyncContextData $context): void
    {
        $this->assertContext($context);
        $this->connection()->table(self::STAGING)->where('sync_run_id', $context->runId)->delete();
    }

    private function assertContext(GameSyncContextData $context): void
    {
        if ($context->dataset !== GameSyncDataset::Online || $context->mode !== GameSyncMode::Snapshot) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ProjectionFailed, 'Incompatible online projection context.',
            );
        }
    }

    private function connection(): Connection
    {
        return $this->database->connection('app');
    }
}
