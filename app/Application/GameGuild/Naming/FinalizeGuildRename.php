<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Naming;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use JsonException;
use PDOException;
use Throwable;

final readonly class FinalizeGuildRename implements GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private RecordGuildActivity $activity,
    ) {}

    /**
     * Publish the confirmed name without changing the guild's identity or relationships.
     *
     * @throws GameBridgeException If the receipt or source guild identity cannot be confirmed.
     * @throws JsonException If the original rename command cannot be decoded.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws ModelNotFoundException If the command, journal entry, or guild no longer exists.
     * @throws QueryException If the guild rename or outbox entry cannot be read or persisted.
     * @throws PDOException If the rename transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model or transaction lifecycle listener fails.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($command->finalized_at !== null) {
                return;
            }
            $journal = GuildOperation::query()->where('operation_key', $command->id)
                ->where('action', 'rename')->firstOrFail();
            $applied = $command->state === 'applied' && $command->result_code === 'renamed';
            $rejected = $command->state === 'rejected' && in_array($command->result_code,
                ['expired', 'invalid_payload', 'guild_changed', 'name_taken'], true);
            if (! $applied && ! $rejected) {
                throw new GameBridgeException('Guild rename requires operator verification.');
            }
            if ($applied) {
                $this->publish($command, $journal);
            }
            if ($rejected) {
                $journal->update(['state' => 'failed']);
            }
            $command->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        });
    }

    /**
     * Compare source identity and read the exact name from the immutable command.
     *
     * @throws GameBridgeException If the source guild identity changed.
     * @throws JsonException If the original rename command cannot be decoded.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws ModelNotFoundException If the source-scoped guild no longer exists.
     * @throws QueryException If the guild rename or outbox entry cannot be read or persisted.
     * @throws Throwable If a guild, journal, or outbox model lifecycle listener fails.
     */
    private function publish(GameBridgeOperation $command, GuildOperation $journal): void
    {
        $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
        $guild = GameGuild::query()->where($command->only(['server_key', 'driver_key', 'driver_profile']))
            ->lockForUpdate()->findOrFail($journal->guild_id);
        if ($guild->external_id !== ($payload['guild_id'] ?? null)
            || $guild->source_created_at !== ($payload['guild_created'] ?? null)
            || ! is_string($payload['name'] ?? null)) {
            throw new GameBridgeException('Guild rename source identity changed.');
        }
        if (in_array($guild->name, [$payload['previous_name'] ?? null, $payload['name']], true)) {
            $guild->update(['name' => $payload['name'], 'name_normalized' => mb_strtolower($payload['name'])]);
        }
        if ($guild->name_hold_operation_id !== null
            && $guild->name_hold_operation_id === ($payload['name_hold_id'] ?? null)) {
            $guild->update(['name_hold_operation_id' => null]);
        }
        $journal->update(['state' => 'confirmed']);
        $this->activity->renamed($guild, $command->id, (string) $payload['previous_name'], $payload['name']);
    }
}
