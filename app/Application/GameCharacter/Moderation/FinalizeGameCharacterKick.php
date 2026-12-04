<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacterKickOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class FinalizeGameCharacterKick implements GameBridgeResultConsumerInterface
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Publish the actual source outcome; delivery alone never claims the player was disconnected.
     *
     * @throws ModelNotFoundException If either durable record disappeared.
     * @throws QueryException|PDOException If acknowledgement persistence fails.
     * @throws Throwable If transaction/model lifecycle extensions fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($command->finalized_at !== null) {
                return;
            }
            $kick = GameCharacterKickOperation::query()->where('bridge_operation_id', $command->id)
                ->lockForUpdate()->firstOrFail();
            $state = $command->state === 'rejected' ? 'rejected' : match ($command->result_code) {
                'completed', 'completed_with_warning' => 'completed',
                'already_offline', 'session_changed', 'superseded' => 'skipped',
                'expired' => 'expired', default => 'review',
            };
            $kick->update(['state' => $state,
                'result_code' => $command->result_code, 'active_character_id' => null]);
            $command->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        }, 3);
    }
}
