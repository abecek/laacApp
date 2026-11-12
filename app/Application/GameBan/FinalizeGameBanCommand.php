<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameBridge\Contracts\GameBridgeProgressConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class FinalizeGameBanCommand implements
    GameBridgeProgressConsumerInterface,
    GameBridgeResultConsumerInterface
{
    public function __construct(
        private GameSyncLock $locks,
        private FinalizeGameBan $finalizer,
        private ResolveGameBanSource $source,
        private DatabaseManager $database,
    ) {}

    /**
     * Source commit progress can restrict the portal before teleport/kick completes, without blocking safe unban.
     *
     * @throws GameBridgeException If receipts or synchronization locks require reconciliation.
     * @throws QueryException|PDOException If publication persistence fails.
     * @throws ModelNotFoundException If a durable business intent disappeared.
     * @throws JsonEncodingException If execution diagnostics cannot be serialized.
     * @throws GameBanConflictException|GameDriverOperationException If the active source is incompatible.
     * @throws GameBanSourceFailureException If fresh authoritative evidence cannot be read.
     * @throws Throwable If transaction/model lifecycle extensions fail.
     */
    public function consumeProgress(GameBridgeOperation $operation): void
    {
        $this->publish($operation);
    }

    /**
     * @throws GameBridgeException If the receipt cannot be verified or another ban publisher owns the dataset.
     * @throws QueryException|PDOException If publication persistence fails.
     * @throws ModelNotFoundException If the durable intent disappeared.
     * @throws JsonEncodingException If diagnostics cannot be serialized.
     * @throws GameBanConflictException|GameDriverOperationException If the active source is incompatible.
     * @throws GameBanSourceFailureException If fresh authoritative evidence cannot be read.
     * @throws Throwable If transaction/model lifecycle extensions fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $this->publish($operation);
    }

    /**
     * Serialize with full ban snapshots; uncertain receipts never authorize inferred source success.
     *
     * @throws GameBridgeException If source receipt/publication cannot be confirmed.
     * @throws QueryException|PDOException If publication persistence fails.
     * @throws ModelNotFoundException If the intent disappeared.
     * @throws JsonEncodingException If diagnostics cannot be serialized.
     * @throws GameBanConflictException|GameDriverOperationException If the active source is incompatible.
     * @throws GameBanSourceFailureException If fresh authoritative evidence cannot be read.
     * @throws Throwable If transaction/model lifecycle extensions fail.
     */
    private function publish(GameBridgeOperation $command): void
    {
        $lock = $this->locks->acquire(GameSyncDataset::AccountBans);
        if ($lock === null) {
            throw new GameBridgeException('Ban publication awaits the current snapshot or writer.');
        }
        try {
            $this->database->connection('app')->transaction(function () use ($command): void {
                $current = GameBridgeOperation::query()->lockForUpdate()->findOrFail($command->id);
                if ($current->finalized_at !== null) {
                    return;
                }
                $intent = GameAccountBanOperation::query()->where('bridge_operation_id', $current->id)
                    ->lockForUpdate()->firstOrFail();
                $this->publishIntent($intent, $current);
                if (in_array($current->state, ['applied', 'rejected'], true)) {
                    $current->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
                }
            }, 3);
        } finally {
            $lock->release();
        }
    }

    /**
     * A receipt proves the command committed; a fresh read decides whether its state is still current.
     *
     * @throws GameBridgeException If acknowledgement evidence is incomplete.
     * @throws QueryException|PDOException If current source/local state cannot be read or published.
     * @throws JsonEncodingException If execution diagnostics cannot be serialized.
     * @throws GameBanConflictException|GameDriverOperationException If the active source is incompatible.
     * @throws GameBanSourceFailureException If fresh authoritative evidence cannot be read.
     * @throws Throwable If finalization transaction/model lifecycle extensions fail.
     */
    private function publishIntent(GameAccountBanOperation $intent, GameBridgeOperation $command): void
    {
        if ($command->state === 'rejected') {
            $intent->update(['state' => $intent->state === 'pending' ? 'failed' : $intent->state,
                'enforcement_state' => 'rejected', 'enforcement_result' => $command->result_payload]);

            return;
        }
        $this->assertMatchesIntent($intent, $command);
        if ($intent->state === 'pending') {
            $this->verifyCurrentSource($intent);
        }
        $receipt = $command->result_payload ?? [];
        $intent->update(['enforcement_state' => (string) ($receipt['enforcement'] ?? 'pending'),
            'enforcement_result' => $receipt]);
    }

    /** @throws GameBridgeException If the acknowledgement is unrelated or has no atomic source commit proof. */
    private function assertMatchesIntent(GameAccountBanOperation $intent, GameBridgeOperation $command): void
    {
        $receipt = $command->result_payload ?? [];
        if ($command->operation !== 'account.ban.'.$intent->action->value.'.v1'
            || $command->server_key !== $intent->getAttribute('server_key')
            || $command->driver_key !== $intent->getAttribute('driver_key')
            || $command->driver_profile !== $intent->getAttribute('driver_profile')) {
            throw new GameBridgeException('Ban acknowledgement belongs to a different business intent.');
        }
        if (($receipt['ban_committed'] ?? null) !== true && ($receipt['ban_committed'] ?? null) !== 1) {
            throw new GameBridgeException('Ban acknowledgement does not contain durable source commit evidence.');
        }
    }

    /**
     * Publish current authoritative data only after the exact command's atomic receipt is known.
     *
     * @throws QueryException|PDOException If source/local persistence cannot be read or finalized.
     * @throws GameBanConflictException|GameDriverOperationException If the active source is incompatible.
     * @throws GameBanSourceFailureException If fresh authoritative evidence cannot be read.
     * @throws Throwable If finalization transaction/model lifecycle extensions fail.
     */
    private function verifyCurrentSource(GameAccountBanOperation $intent): void
    {
        $source = $this->source->resolve();
        $identity = $source->readBanIdentity($intent->external_account_id);
        $ban = $source->readAccountBan($intent->external_account_id);
        if ($identity?->fingerprint() !== $intent->identity_fingerprint
            || $ban?->fingerprint() !== $intent->after_fingerprint) {
            $intent->update(['state' => 'review']);

            return;
        }
        $this->finalizer->finish($intent, $ban);
    }
}
