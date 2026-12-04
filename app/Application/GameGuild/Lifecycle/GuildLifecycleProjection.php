<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GuildLifecycleProjection
{
    public function __construct(private DatabaseManager $database, private GuildLifecycleIntents $intents) {}

    /**
     * Called only inside a complete guild publication: archive missing identities and invalidate stale tenure.
     * Processing commands retain their independent result/reconciliation lifecycle.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If publication metadata cannot be persisted.
     * @throws Throwable If archive/audit model listeners fail, rolling back the entire publication.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     */
    public function publish(array $scope): void
    {
        $missing = GameGuild::query()->where($scope)->whereNotNull('source_missing_at')->whereNull('deleted_at')
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($missing as $guild) {
            $guild->update(['deleted_at' => now(), 'leadership_attention' => false]);
            $pending = GuildLifecycleOperation::query()->where('guild_id', $guild->id)
                ->whereIn('state', ['waiting', 'attention'])->whereNull('bridge_operation_id')
                ->lockForUpdate()->get();
            foreach ($pending as $operation) {
                $operation->update(['state' => 'external_deleted', 'active_guild_id' => null,
                    'result_code' => 'guild_missing']);
                $this->intents->audit($guild, $operation, 'external_deleted');
            }
        }
        $connection = $this->database->connection('app');
        // An absence breaks continuous membership; no date is inferred for newly imported memberships.
        $connection->table('game_guild_memberships')->where($scope)->whereNotNull('source_missing_at')
            ->update(['joined_at' => null, 'joined_provenance' => null]);
        $connection->table('game_guild_memberships')->where($scope)->whereNotNull('joined_at')
            ->whereNotExists(function ($query) use ($scope): void {
                $query->selectRaw('1')->from('game_guilds')->where($scope)
                    ->whereColumn('game_guilds.external_id', 'game_guild_memberships.guild_id')
                    ->whereColumn('game_guilds.source_created_at', 'game_guild_memberships.joined_guild_birth')
                    ->whereNull('game_guilds.source_missing_at')->whereNull('game_guilds.deleted_at');
            })->update(['joined_at' => null, 'joined_provenance' => null, 'joined_guild_birth' => null]);
    }

    /**
     * Clear old continuity before upsert overwrites source absence or a character's previous guild association.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     * @param  list<array<string, int|string|null>>  $rows
     *
     * @throws QueryException If continuity observations cannot be read or cleared.
     */
    public function beforeMemberships(array $scope, array $rows): void
    {
        $existing = GameGuildMembership::query()->where($scope)
            ->whereIn('external_id', array_column($rows, 'external_id'))
            ->whereNotNull('joined_at')->get()->keyBy('external_id');
        $ids = [];
        foreach ($rows as $row) {
            $old = $existing->get($row['external_id']);
            if ($old !== null && ($old->source_missing_at !== null || $old->guild_id !== $row['guild_id'])) {
                $ids[] = $old->id;
            }
        }
        GameGuildMembership::query()->whereIn('id', $ids)
            ->update(['joined_at' => null, 'joined_provenance' => null, 'joined_guild_birth' => null]);
    }
}
