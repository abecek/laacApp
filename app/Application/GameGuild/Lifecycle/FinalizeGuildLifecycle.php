<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameGuild\GuildLifecycleOutcomePolicy;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class FinalizeGuildLifecycle implements GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private SynchronizeGuilds $sync,
        private GuildCharacterReservations $reservations,
        private GuildLifecycleIntents $intents,
        private GuildLifecycleOutcomePolicy $policy,
        private SynchronizeHouses $houses,
    ) {}

    /**
     * Confirm publication before releasing reservations; acknowledged source success is never replayed.
     *
     * @throws GameBridgeException If source/result/publication cannot confirm the operation.
     * @throws JsonException If immutable evidence is corrupt.
     * @throws JsonEncodingException If audit persistence cannot encode evidence.
     * @throws QueryException If state/publication cannot be read or saved.
     * @throws ModelNotFoundException If the durable intent has disappeared.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If publication or transaction/model extensions fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Local command payload integrity check failed.');
        }
        $payload = json_decode($operation->payload, true, 32, JSON_THROW_ON_ERROR);
        if ($operation->state === 'applied') {
            $this->confirmProjection($operation, $payload);
        }
        $this->finalize($operation);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If acknowledgement/publication cannot confirm the source result.
     * @throws ModelNotFoundException If the source incarnation is absent locally.
     * @throws QueryException If publication state cannot be read or journaled.
     * @throws Throwable If publication extensions fail outside their handled boundary.
     */
    private function confirmProjection(GameBridgeOperation $operation, array $payload): void
    {
        $expected = $payload['action'] === 'dissolve' ? 'guild_dissolved' : 'leadership_transferred';
        if ($operation->result_code !== $expected) {
            throw new GameBridgeException('Unsupported guild lifecycle acknowledgement.');
        }
        $result = $this->sync->synchronize(GameSyncDataset::Guilds);
        $guild = GameGuild::query()->where($operation->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('external_id', $payload['guild_id'])->where('source_created_at', $payload['guild_created'])
            ->firstOrFail();
        $confirmed = $payload['action'] === 'dissolve' ? $guild->deleted_at !== null
            : $guild->leader_id === $payload['target_id'] && $guild->source_missing_at === null;
        if ($result->status !== GameSyncStatus::Completed || ! $confirmed) {
            throw new GameBridgeException('The game confirmed the change; local synchronization is pending.');
        }
        $this->confirmTransferredHouses($operation);
    }

    /**
     * Wait for local house publication only when the engine reports a house representative transfer.
     *
     * @throws GameBridgeException If the source receipt or affected house publication cannot be confirmed.
     * @throws QueryException If recording a house synchronization failure is unavailable.
     */
    private function confirmTransferredHouses(GameBridgeOperation $operation): void
    {
        $count = $operation->result_payload['house_representative_count'] ?? null;
        if ($operation->result_code !== 'leadership_transferred' || $count === null) {
            return;
        }
        $number = filter_var($count, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! is_int($number)) {
            throw new GameBridgeException('The guild house transfer receipt has an invalid house count.');
        }
        if ($this->houses->synchronizeTransfer($operation, $number)->status !== GameSyncStatus::Completed) {
            throw new GameBridgeException('The game confirmed the transfer; local house synchronization is pending.');
        }
    }

    /**
     * Commit the business result, audit and reservation release together, once per immutable source command.
     *
     * @throws GameBridgeException If the locked business/command states conflict.
     * @throws ModelNotFoundException If durable intent/command rows disappeared.
     * @throws QueryException If finalization persistence fails.
     * @throws JsonEncodingException If audit evidence cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If model/transaction listeners fail.
     */
    private function finalize(GameBridgeOperation $operation): void
    {
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $selection = GuildLifecycleOperation::query()->where('bridge_operation_id', $operation->id)->firstOrFail();
            $guild = GameGuild::query()->lockForUpdate()->findOrFail($selection->guild_id);
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            $intent = GuildLifecycleOperation::query()->lockForUpdate()->findOrFail($selection->id);
            if ($command->finalized_at !== null) {
                return;
            }
            if (! in_array($command->state, ['applied', 'rejected'], true) || $intent->state !== 'processing') {
                throw new GameBridgeException('Guild lifecycle state requires verification.');
            }
            $retry = $this->policy->retry($intent->action, $intent->mode, $command->state, $command->result_code);
            $intent->update(['state' => $command->state === 'applied' ? 'completed' : ($retry ? 'waiting' : 'rejected'),
                'result_code' => $command->result_code,
                'active_guild_id' => $retry ? $guild->id : null]);
            $this->intents->audit($guild, $intent, $intent->state);
            if ($retry) {
                $intent->update(['bridge_operation_id' => null, 'due_at' => now()->addMinute()]);
            }
            if ($command->state === 'applied') {
                $guild->update(['leadership_attention' => false]);
            }
            $this->reservations->release($command->id);
            $command->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        }, 3);
    }
}
