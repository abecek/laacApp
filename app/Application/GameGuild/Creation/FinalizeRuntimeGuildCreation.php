<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Creation;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Includes documented publication and database exceptions. */
final readonly class FinalizeRuntimeGuildCreation implements
    GameBridgeExpiryConsumerInterface,
    GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private SynchronizeGuilds $sync,
        private GuildCharacterReservations $reservations,
    ) {}

    /** The source resumes existing execution evidence or rejects expiry before any first write. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return $operation->operation === RequestRuntimeGuildCreation::OPERATION;
    }

    /**
     * Link source evidence to the intent, then finalize only after the scoped guild is published.
     *
     * @throws GameBridgeException If the receipt disagrees with the intent or local publication remains pending.
     * @throws ModelNotFoundException If the originating operation or command is missing.
     * @throws QueryException If evidence or finalization state cannot be read or persisted.
     * @throws JsonEncodingException If the operation journal cannot serialize the confirmed result.
     * @throws PDOException If the publication transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction, synchronization or model listeners fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if ($operation->finalized_at !== null) {
            return;
        }

        $scope = $operation->only(['server_key', 'driver_key', 'driver_profile']);
        $journal = GuildOperation::query()->where($scope)->where('action', 'create')
            ->where('operation_key', $operation->id)->firstOrFail();
        $applied = $operation->state === 'applied' && $operation->result_code === 'created';
        if ($applied) {
            $this->publish($operation, $journal, $scope);
        } elseif ($operation->state !== 'rejected' || ! in_array($operation->result_code, [
            'expired', 'invalid_payload', 'runtime_unavailable', 'ownership_changed', 'character_ineligible',
            'premium_required', 'character_too_new', 'already_member', 'leadership_limit', 'banned',
            'name_taken', 'creation_conflict', 'rank_invalid',
        ], true)) {
            throw new GameBridgeException('Guild creation requires operator verification.');
        }

        $this->database->connection('app')->transaction(function () use ($operation, $journal, $applied): void {
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($command->finalized_at !== null) {
                return;
            }
            $current = GuildOperation::query()->lockForUpdate()->findOrFail($journal->id);
            $current->update(['state' => $applied ? 'confirmed' : 'failed',
                'payload' => [...$current->payload, 'result_code' => $command->result_code]]);
            $this->reservations->release($command->id);
            $command->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /** @param array<string, mixed> $scope */
    private function publish(GameBridgeOperation $operation, GuildOperation $journal, array $scope): void
    {
        $receipt = $operation->result_payload;
        $guildId = $receipt['guild_id'] ?? null;
        if (! is_string($guildId) || ! preg_match('/^[1-9][0-9]{0,9}$/D', $guildId)
            || ($receipt['guild_created'] ?? null) !== $journal->payload['created_at']
            || ($receipt['character_id'] ?? null) !== $journal->payload['character_id']) {
            throw new GameBridgeException('Guild creation receipt does not match the request.');
        }

        $this->recordSourceCommit($journal, $guildId);
        $this->sync->synchronize(GameSyncDataset::Guilds);
        $guild = GameGuild::query()->where($scope)->where('external_id', $guildId)
            ->where('source_created_at', $receipt['guild_created'])->whereNull('source_missing_at')->first();
        $membership = GameGuildMembership::query()->where($scope)->where('guild_id', $guildId)
            ->where('character_id', $receipt['character_id'])->whereNull('source_missing_at')->exists();
        if ($guild === null || $journal->refresh()->guild_id !== $guild->id
            || $guild->leader_id !== $receipt['character_id'] || ! $membership) {
            throw new GameBridgeException('The game confirmed guild creation; local synchronization is pending.');
        }
    }

    /** Make the confirmed source identity available to the existing description publisher. */
    private function recordSourceCommit(GuildOperation $journal, string $guildId): void
    {
        $this->database->connection('app')->transaction(function () use ($journal, $guildId): void {
            $current = GuildOperation::query()->lockForUpdate()->findOrFail($journal->id);
            if ($current->state === 'prepared') {
                $current->update(['state' => 'game_committed',
                    'payload' => [...$current->payload, 'external_guild_id' => $guildId]]);
            }
        }, 3);
    }
}
