<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Membership;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildMemberOperation;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class FinalizeGuildMemberChange implements GameBridgeResultConsumerInterface
{
    public function __construct(
        private SynchronizeGuilds $sync,
        private GuildCharacterReservations $reservations,
        private DatabaseManager $database,
    ) {}

    /**
     * Acknowledge only terminal source outcomes; source success retries projection refresh, never the mutation.
     *
     * @throws GameBridgeException If payload/result integrity or the refreshed publication cannot confirm the outcome.
     * @throws JsonException If immutable payload bytes cannot be decoded.
     * @throws JsonEncodingException If the operation audit cannot be serialized by its Eloquent cast.
     * @throws ModelNotFoundException If the local intent or business operation is unavailable.
     * @throws QueryException If publication checks, audit or reservation updates fail.
     * @throws PDOException If local finalization cannot begin, commit or roll back.
     * @throws Throwable If synchronization extensions or transaction/model listeners fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Local command payload integrity check failed.');
        }
        $payload = json_decode($operation->payload, true, 32, JSON_THROW_ON_ERROR);
        $scope = $operation->only(['server_key', 'driver_key', 'driver_profile']);
        if ($operation->state === 'applied') {
            $this->confirmProjection($operation, $payload, $scope);
        }
        $this->database->connection('app')->transaction(function () use ($operation, $scope): void {
            $current = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($current->finalized_at !== null) {
                return;
            }
            $change = GuildMemberOperation::query()->where('bridge_operation_id', $current->id)
                ->lockForUpdate()->firstOrFail();
            if (! in_array($current->state, ['applied', 'rejected'], true) || $change->state !== 'processing') {
                throw new GameBridgeException('Guild member operation requires verification.');
            }
            $change->update(['state' => $current->state === 'applied' ? 'completed' : 'rejected',
                'result_code' => $current->result_code]);
            GuildOperation::query()->create([...$scope, 'guild_id' => $change->guild_id,
                'operation_key' => (string) Str::ulid(), 'user_id' => $current->user_id,
                'action' => 'guild_member_'.$change->action.'_'.$change->state, 'state' => 'confirmed',
                'payload' => ['bridge_id' => $current->id, 'character_id' => $change->character_id,
                    'actor_character_id' => $change->actor_character_id, 'result_code' => $current->result_code,
                    'after' => $current->result_payload]]);
            $this->reservations->release($current->id);
            $current->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $scope
     *
     * @throws GameBridgeException If a source acknowledgement is unsupported or local publication is not ready.
     * @throws QueryException If local membership/publication state cannot be read.
     * @throws Throwable If a synchronization extension propagates a failure outside its catch boundary.
     */
    private function confirmProjection(GameBridgeOperation $operation, array $payload, array $scope): void
    {
        $leaving = in_array($payload['action'], ['leave', 'kick'], true);
        if ($operation->result_code !== ($leaving ? 'member_removed' : 'rank_changed')) {
            throw new GameBridgeException('Unsupported member-change acknowledgement.');
        }
        $result = $this->sync->synchronize(GameSyncDataset::Guilds);
        $membership = GameGuildMembership::query()->where($scope)->where('guild_id', $payload['guild_id'])
            ->where('character_id', $payload['character_id'])->whereNull('source_missing_at')->first();
        $confirmed = $leaving ? $membership === null : $membership !== null
            && (string) $membership->data['rank_id'] === (string) ($operation->result_payload['rank_id'] ?? '');
        if ($result->status !== GameSyncStatus::Completed || ! $confirmed) {
            throw new GameBridgeException('The game confirmed the change; local synchronization is pending.');
        }
    }
}
