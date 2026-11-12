<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") The boundary explicitly documents propagated exception types.
 */
final readonly class QueueGameBanCommand
{
    public function __construct(
        private GameBridgeConnection $bridge,
        private GameBanConfiguration $configuration,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Reject enhanced writes before recording an intent; direct mode never probes the bridge.
     *
     * @throws GameBanConflictException If enhanced mode cannot reach a compatible source handler.
     * @throws GameDriverOperationException If the active profile cannot initialize.
     * @throws InvalidArgumentException If the configured writer mode is unknown.
     */
    public function assertAvailable(GameBanAction $action): void
    {
        if (! $this->configuration->bridgeWrites()) {
            return;
        }
        try {
            $this->bridge->requireOperation('account.ban.'.$action->value.'.v1');
        } catch (GameBridgeException $exception) {
            throw new GameBanConflictException($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * Called inside the ban intent transaction; source identity hashes avoid storing contact details in the bus.
     *
     * @throws JsonException If immutable source evidence cannot be encoded.
     * @throws QueryException If the command/intent cannot be persisted atomically.
     * @throws JsonEncodingException If a model cast cannot encode a record.
     * @throws InvalidArgumentException If the configured writer mode is unknown.
     * @throws Throwable If a command/intent model lifecycle listener fails.
     */
    public function record(
        GameAccountBanOperation $operation,
        GameBanIdentity $identity,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): void {
        if (! $this->configuration->bridgeWrites()) {
            return;
        }
        $payload = json_encode(['account_id' => $identity->accountId,
            'name_hash' => hash('sha256', strtolower(trim($identity->nickname))),
            'email_hash' => hash('sha256', strtolower(trim($identity->email))),
            'before' => $this->row($before), 'after' => $this->row($after)], JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([...$this->configuration->scope(),
            'id' => (string) Str::ulid(), 'user_id' => $operation->user_id,
            'operation' => 'account.ban.'.$operation->action->value.'.v1',
            'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + max(30, min(600, (int) config('game-bridge.command_ttl_seconds', 120)))]);
        $operation->update(['bridge_operation_id' => $command->id, 'enforcement_state' => 'queued']);
    }

    /**
     * Best-effort delivery after the local transaction; the scheduler retries the same immutable command.
     *
     * @throws ModelNotFoundException If the linked durable command disappeared.
     * @throws QueryException If delivery diagnostics cannot be persisted.
     * @throws Throwable If a diagnostic model listener fails.
     */
    public function dispatch(GameAccountBanOperation $operation): bool
    {
        if ($operation->bridge_operation_id === null) {
            return false;
        }
        $this->reconcile->run(GameBridgeOperation::query()->findOrFail($operation->bridge_operation_id));

        return true;
    }

    /** @return array{reason: string, banned_at: int, expires_at: int, banned_by: string}|null */
    private function row(?GameBanRecord $record): ?array
    {
        return $record === null ? null : ['reason' => $record->reason, 'banned_at' => $record->bannedAt,
            'expires_at' => $record->expiresAt, 'banned_by' => $record->moderatorId];
    }
}
