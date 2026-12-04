<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Activity;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GuildActivity;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class FinalizeGuildActivity implements GameBridgeResultConsumerInterface
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Finalize presentation evidence only, even when no guild channel or online recipient existed.
     *
     * @throws GameBridgeException If an unsupported acknowledgement is presented.
     * @throws QueryException If finalization cannot commit.
     * @throws PDOException If the local transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction listeners propagate a failure.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Local command payload integrity check failed.');
        }
        $valid = $operation->state === 'applied' ? $operation->result_code === 'attempted'
            : ($operation->state === 'rejected'
                && in_array($operation->result_code, ['expired', 'invalid_payload', 'guild_changed'], true));
        if ($operation->operation !== 'guild.activity.v1' || ! $valid) {
            throw new GameBridgeException('Unsupported guild activity acknowledgement.');
        }
        $this->database->connection('app')->transaction(function () use ($operation): void {
            GuildActivity::query()->where('bridge_operation_id', $operation->id)->whereNull('finished_at')
                ->update(['finished_at' => now(), 'result_code' => $operation->result_code]);
            GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
                ->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        });
    }
}
