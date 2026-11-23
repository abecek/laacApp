<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use App\Models\GameHouse\HouseRentBill;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ResolveGuildHouseRentReview
{
    public function __construct(
        private HouseConfiguration $houses,
        private ResolveHouseRentPayer $payers,
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
        private HouseRentConfiguration $rent,
        private GameBridgeConnection $bridge,
        private QueueHouseDisposition $disposition,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Apply an audited decision to the current guild rent review and dispatch a repossession after commit.
     *
     * @throws AuthorizationException If the administrator lacks house management permission.
     * @throws ValidationException If the review changed or the selected decision cannot be applied.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the house scope or rent configuration is invalid.
     * @throws JsonException If the repossession payload or review audit cannot be encoded.
     * @throws ModelNotFoundException If the house is unavailable or the command disappears during reconciliation.
     * @throws QueryException If review state or reconciliation diagnostics cannot be read or persisted.
     * @throws PDOException If the review transaction cannot begin, commit, or roll back.
     * @throws Throwable If a transaction callback, model lifecycle listener or reconciliation reporter fails.
     */
    public function resolve(
        int $houseId,
        string $decision,
        string $reason,
        ?int $expectedBillId = null,
    ): ?GameBridgeOperation {
        $actor = $this->permissions->currentAdminUser();
        if ($actor === null || ! $this->permissions->currentCan(AdminPermissionKey::GameHousesManage)) {
            throw new AuthorizationException;
        }
        $reason = trim($reason);
        if (! in_array($decision, ['extend', 'waive', 'repossess'], true)
            || $reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Select a decision and enter an audit reason.']);
        }
        if ($decision === 'repossess') {
            $this->requireGuildRepossession();
        }
        $command = $this->database->connection('app')->transaction(function () use (
            $houseId, $decision, $reason, $actor, $expectedBillId,
        ): ?GameBridgeOperation {
            $house = GameHouse::query()->where($this->houses->getScope())->whereNull('source_missing_at')
                ->lockForUpdate()->findOrFail($houseId);
            $bill = $this->getReviewBill($house, $expectedBillId);
            $command = $this->applyDecision($house, $bill, $decision);
            $audit = ['rent_bill_id' => $bill->id, 'rent_review_decision' => $decision];
            if ($command !== null) {
                $audit['bridge_operation_id'] = $command->id;
            }
            $this->database->connection('app')->table('game_house_audits')->insert([
                'house_id' => $houseId, 'admin_id' => $actor->id, 'reason' => $reason, 'created_at' => now(),
                'data' => json_encode($audit, JSON_THROW_ON_ERROR),
            ]);

            return $command;
        }, 3);
        if ($command !== null) {
            $this->reconcile->run($command);
        }

        return $command;
    }

    /**
     * Fail before recording a repossession if the running bridge does not support it.
     *
     * @throws InvalidArgumentException If the house mode configuration is invalid.
     * @throws ValidationException If the decision or required bridge capability is unavailable.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     */
    private function requireGuildRepossession(): void
    {
        if (! $this->rent->isEnabled()) {
            throw ValidationException::withMessages(['decision' => 'LAAC rent collection must be enabled.']);
        }
        try {
            $this->bridge->requireOperation(
                QueueHouseDisposition::GUILD_OPERATION,
                'The game server has not enabled guild house repossession.',
            );
        } catch (GameBridgeException $exception) {
            throw ValidationException::withMessages(['decision' => $exception->getMessage()]);
        }
    }

    /**
     * Lock out auctions and other ownership changes until TFS confirms the approved repossession.
     *
     * @throws ValidationException If current ownership or an open operation prevents repossession.
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If review state cannot be read or persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    private function queueRepossession(GameHouse $house, HouseRentBill $bill): GameBridgeOperation
    {
        if ($house->native_bid_end !== 0 || $house->activeAuction()->lockForUpdate()->first() !== null) {
            throw ValidationException::withMessages([
                'decision' => 'Resolve the active auction before taking back the house.',
            ]);
        }
        $payer = $this->payers->getPayer($house);
        if ($payer === null || $payer['guild'] === '0' || $house->ownership_revision === null) {
            throw ValidationException::withMessages([
                'decision' => 'The guild and its current leader must be synchronized.',
            ]);
        }
        $case = HousePossessionCase::query()->updateOrCreate([
            'house_id' => $house->id, 'ownership_key' => $bill->ownership_key,
            'reason' => 'guild_rent', 'event_at' => $bill->due_at,
        ], ['state' => 'protected', 'protected_until' => $bill->protected_until ?? time(), 'result_code' => null]);

        return $this->disposition->queueGuildRent($house, $case, $payer['character'], $payer['user'], $payer['guild']);
    }

    /**
     * Only an unresolved bill for the currently confirmed guild can be moderated.
     *
     * @throws ValidationException If the current review cannot be moderated.
     * @throws QueryException If the bill or ownership evidence cannot be read.
     * @throws Throwable If a retrieved-model lifecycle listener fails.
     */
    private function getReviewBill(GameHouse $house, ?int $expectedBillId): HouseRentBill
    {
        $bill = $house->activeRentBill()->where('state', 'review')->lockForUpdate()->first();
        if ($bill === null || ($expectedBillId !== null && $expectedBillId !== $bill->id)
            || $bill->pending_command_id !== null || $house->market_held
            || ($this->payers->getPayer($house)['guild'] ?? '0') === '0'
            || $bill->ownership_key !== $this->payers->getOwnershipKey($house)
            || $house->possessionCases()->where('state', 'pending')->exists()) {
            throw ValidationException::withMessages(['reason' => 'This guild house rent review changed.']);
        }

        return $bill;
    }

    /**
     * Keep the bill open until TFS confirms an approved repossession.
     *
     * @throws ValidationException If current ownership or an open operation prevents repossession.
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If review state cannot be read or persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    private function applyDecision(GameHouse $house, HouseRentBill $bill, string $decision): ?GameBridgeOperation
    {
        if ($decision === 'repossess') {
            return $this->queueRepossession($house, $bill);
        }
        if ($decision === 'extend') {
            $bill->update(['state' => 'overdue', 'protected_until' => time() + $bill->grace_seconds]);

            return null;
        }
        $bill->update(['state' => 'waived', 'active_house_id' => null, 'next_attempt_at' => null]);
        $house->update(['next_rent_at' => time() + $bill->interval_seconds]);

        return null;
    }
}
