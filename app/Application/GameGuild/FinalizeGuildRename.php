<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\DatabaseManager;

final readonly class FinalizeGuildRename implements GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private RecordGuildActivity $activity,
    ) {}

    /** Publish the confirmed name without changing the guild's identity or relationships. */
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

    /** Compare source identity and read the exact name from the immutable command. */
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
