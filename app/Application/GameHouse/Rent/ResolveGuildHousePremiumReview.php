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
 * Coordinates the audited premium review.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel validation messages are constructed at the action boundary.
 */
final readonly class ResolveGuildHousePremiumReview
{
    public function __construct(
        private HouseConfiguration $houses,
        private HouseRentConfiguration $rent,
        private ReadGuildHousePremium $premium,
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
        private ResolveHouseRentPayer $payers,
        private GameBridgeConnection $bridge,
        private QueueHouseDisposition $disposition,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Commit the case decision and audit before delivering any native repossession request.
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
    public function resolve(int $houseId, int $caseId, string $decision, string $reason): ?GameBridgeOperation
    {
        $actor = $this->permissions->currentAdminUser();
        if ($actor === null || ! $this->permissions->currentCan(AdminPermissionKey::GameHousesManage)) {
            throw new AuthorizationException;
        }
        $reason = trim($reason);
        $this->validateDecision($decision, $reason);
        $command = $this->database->connection('app')->transaction(function () use (
            $houseId, $caseId, $decision, $reason, $actor,
        ): ?GameBridgeOperation {
            $house = GameHouse::query()->where($this->houses->getScope())->whereNull('source_missing_at')
                ->where('market_held', false)->lockForUpdate()->findOrFail($houseId);
            $case = $this->premium->getCurrent($house);
            if ($case === null || $case->id !== $caseId || $case->state !== 'review') {
                throw ValidationException::withMessages(['decision' => 'This guild house premium review changed.']);
            }
            $command = $this->applyDecision($house, $case, $decision);
            $this->database->connection('app')->table('game_house_audits')->insert([
                'house_id' => $houseId, 'admin_id' => $actor->id, 'reason' => $reason, 'created_at' => now(),
                'data' => json_encode(['possession_case_id' => $caseId, 'premium_review_decision' => $decision,
                    'bridge_operation_id' => $command?->id], JSON_THROW_ON_ERROR),
            ]);

            return $command;
        }, 3);
        if ($command !== null) {
            $this->reconcile->run($command);
        }

        return $command;
    }

    /**
     * Require the dedicated native capability only for the destructive decision.
     *
     * @throws InvalidArgumentException If the house mode configuration is invalid.
     * @throws ValidationException If the decision or required bridge capability is unavailable.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     */
    private function validateDecision(string $decision, string $reason): void
    {
        if ($this->houses->getMode() !== 'read_write' || ! $this->rent->isOwnershipPremiumRequired()
            || ! in_array($decision, ['extend', 'close', 'repossess'], true)
            || $reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['decision' => 'Select a decision and enter an audit reason.']);
        }
        if ($decision !== 'repossess') {
            return;
        }
        try {
            $this->bridge->requireOperation(QueueHouseDisposition::GUILD_PREMIUM_OPERATION,
                'The game server has not enabled guild house repossession for premium.');
        } catch (GameBridgeException $exception) {
            throw ValidationException::withMessages(['decision' => $exception->getMessage()]);
        }
    }

    /**
     * Update only the premium case, leaving the bill and rent schedule as they were.
     *
     * @throws InvalidArgumentException If the premium grace period is invalid.
     * @throws ValidationException If current ownership or an open operation prevents repossession.
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If review state cannot be read or persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    private function applyDecision(
        GameHouse $house,
        HousePossessionCase $case,
        string $decision,
    ): ?GameBridgeOperation {
        if ($decision === 'repossess') {
            return $this->queueRepossession($house, $case);
        }
        if ($decision === 'extend') {
            $case->update(['state' => 'informational', 'next_premium_notice_at' => null,
                'protected_until' => time() + $this->rent->getSeconds('premium_grace')]);

            return null;
        }
        $case->update(['state' => 'resolved', 'result_code' => 'admin_closed']);

        return null;
    }

    /**
     * Refuse to race a payment, auction, or another native ownership command.
     *
     * @throws ValidationException If current ownership or an open operation prevents repossession.
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If review state cannot be read or persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    private function queueRepossession(GameHouse $house, HousePossessionCase $case): GameBridgeOperation
    {
        if ($house->native_bid_end !== 0 || $house->activeAuction()->lockForUpdate()->first() !== null) {
            throw ValidationException::withMessages(['decision' => 'Resolve the active auction first.']);
        }
        if ($house->activeRentBill()->lockForUpdate()->first()?->pending_command_id !== null
            || $house->possessionCases()->where('state', 'pending')->exists()) {
            throw ValidationException::withMessages(['decision' => 'Wait for the pending house operation.']);
        }
        $payer = $this->payers->getPayer($house);
        if ($payer === null || $payer['guild'] === '0' || ! $house->ownership_revision) {
            throw ValidationException::withMessages(['decision' => 'Synchronize the guild and current leader first.']);
        }

        return $this->disposition->queueGuildPremium(
            $house, $case, $payer['character'], $payer['user'], $payer['guild'],
        );
    }
}
