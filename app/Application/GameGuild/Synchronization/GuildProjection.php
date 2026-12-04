<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Synchronization;

use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameGuild\Creation\PublishCreatedGuildDescriptions;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Lifecycle\GuildLifecycleProjection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use JsonException;
use Throwable;

final readonly class GuildProjection
{
    public const array TABLES = ['guilds' => 'game_guilds', 'ranks' => 'game_guild_ranks',
        'memberships' => 'game_guild_memberships', 'invites' => 'game_guild_invites',
        'wars' => 'game_guild_wars', 'kills' => 'game_guild_war_kills'];

    public function __construct(
        private DatabaseManager $database,
        private PublishCreatedGuildDescriptions $descriptions,
        private GuildLifecycleProjection $lifecycle,
    ) {}

    /**
     * Publish source-owned columns; both local descriptions, recruitment and avatar survive source refreshes.
     *
     * @throws QueryException If any projection write fails; caller owns the publication transaction.
     * @throws JsonException If a source row cannot be serialized losslessly.
     * @throws JsonEncodingException If archival lifecycle evidence cannot be serialized in its audit row.
     * @throws Throwable If a model listener fails while binding pending confirmed creation metadata.
     */
    public function publish(GameGuildSnapshotData $snapshot, GameSyncContextData $context): void
    {
        $connection = $this->database->connection('app');
        $scope = ['server_key' => $context->serverKey, 'driver_key' => $context->driverKey,
            'driver_profile' => $context->driverProfile];
        foreach ($snapshot->datasets as $kind => $rows) {
            $table = self::TABLES[$kind];
            foreach (array_chunk($rows, 250) as $chunk) {
                if ($kind === 'memberships') {
                    $this->lifecycle->beforeMemberships($scope, $chunk);
                }
                $values = [];
                foreach ($chunk as $row) {
                    $values[] = [...$scope, ...$this->columns($kind, $row), 'external_id' => $row['external_id'],
                        'data' => json_encode($row, JSON_THROW_ON_ERROR), 'last_sync_run_id' => $context->runId,
                        'source_missing_at' => null, 'observed_at' => now(),
                        'created_at' => now(), 'updated_at' => now()];
                }
                $identity = [...array_keys($scope), 'external_id'];
                if ($kind === 'guilds') {
                    $identity[] = 'source_created_at';
                }
                $updates = array_diff(array_keys($values[0]),
                    [...$identity, 'created_at', 'description', 'short_description']);
                $connection->table($table)->upsert($values,
                    $identity, array_values($updates));
            }
            $connection->table($table)->where($scope)->where('last_sync_run_id', '!=', $context->runId)
                ->whereNull('source_missing_at')->update(['source_missing_at' => now(), 'updated_at' => now()]);
        }
        if (isset($snapshot->datasets['guilds'])) {
            $this->descriptions->publish($scope);
            $this->lifecycle->publish($scope);
        }
    }

    /**
     * @param  array<string, int|string|null>  $row
     * @return array<string, int|string|null>
     */
    private function columns(string $kind, array $row): array
    {
        return match ($kind) {
            'guilds' => ['name' => $row['name'], 'name_normalized' => mb_strtolower(trim((string) $row['name'])),
                'leader_id' => $row['leader_id'], 'source_created_at' => $row['creationdata'],
                'description' => isset($row['description']) ? strip_tags((string) $row['description']) : null],
            'wars' => ['guild_one_id' => $row['guild_one_id'], 'guild_two_id' => $row['guild_two_id'],
                'state' => (int) $row['ended'] > 0 ? 'ended'
                    : match ((int) $row['status']) {
                        1 => 'active', 0 => 'pending', default => 'unknown'
                    }],
            'memberships', 'invites' => ['guild_id' => $row['guild_id'], 'character_id' => $row['character_id']],
            'kills' => ['guild_id' => $row['guild_id'], 'target_guild_id' => $row['target_guild_id'],
                'war_id' => $row['war_id'], 'occurred_at' => $row['occurred_at']],
            default => ['guild_id' => $row['guild_id']],
        };
    }
}
