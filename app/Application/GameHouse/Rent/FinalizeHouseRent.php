<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseRentAttempt;
use App\Models\GameHouse\HouseRentBill;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final readonly class FinalizeHouseRent implements GameBridgeExpiryConsumerInterface, GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private ResolveHouseRentPayer $payers,
    ) {}

    /** TFS checks native evidence before rejecting an expired first execution. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return $operation->operation === AdvanceHouseRent::OPERATION;
    }

    /**
     * Close or reschedule a bill atomically with the engine receipt.
     *
     * @throws GameBridgeException If the receipt cannot be matched to the pending charge.
     * @throws ModelNotFoundException If the attempt, bill, house or command no longer exists.
     * @throws QueryException If the charge or next collection cannot be stored.
     * @throws PDOException If starting, committing or rolling back the transaction fails.
     * @throws Throwable If a model listener fails.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $attempt = HouseRentAttempt::query()->where('bridge_operation_id', $operation->id)->firstOrFail();
        $this->database->connection('app')->transaction(function () use ($operation, $attempt): void {
            $house = GameHouse::query()->lockForUpdate()->findOrFail($attempt->bill->house_id);
            $bill = HouseRentBill::query()->lockForUpdate()->findOrFail($attempt->bill_id);
            $current = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($current->finalized_at !== null) {
                return;
            }
            if ($bill->pending_command_id !== $current->id) {
                throw new GameBridgeException('House rent command does not match the pending attempt.');
            }
            $code = $current->result_code;
            $this->applyOutcome($current, $attempt, $bill, $house);
            $attempt->update(['state' => $current->state, 'result_code' => $code]);
            $bill->update(['pending_command_id' => null]);
            $current->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /**
     * Apply only source outcomes whose billing effect is understood.
     *
     * @throws GameBridgeException If the outcome or receipt requires operator verification.
     * @throws QueryException If the payment result cannot be stored.
     * @throws Throwable If a model listener fails.
     */
    private function applyOutcome(
        GameBridgeOperation $command,
        HouseRentAttempt $attempt,
        HouseRentBill $bill,
        GameHouse $house,
    ): void {
        if ($command->state === 'applied' && $command->result_code === 'rent_paid') {
            $this->recordPayment($command, $attempt, $bill, $house);

            return;
        }
        if ($command->state !== 'rejected') {
            throw new GameBridgeException('House rent requires operator verification.');
        }
        if ($command->result_code === 'insufficient_funds') {
            $nextAttemptAt = filter_var($command->result_payload['nextAttemptAt'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]);
            $this->recordArrears($bill, $attempt, $nextAttemptAt === false ? null : $nextAttemptAt);

            return;
        }
        if (! in_array($command->result_code,
            ['expired', 'ownership_changed', 'market_held', 'native_rent_enabled'], true)) {
            throw new GameBridgeException('House rent requires operator verification.');
        }
        $bill->update(['next_attempt_at' => time() + $bill->retry_seconds]);
    }

    /**
     * Validate the exact charge before changing the billing schedule.
     *
     * @throws GameBridgeException If the receipt does not match the current attempt.
     * @throws QueryException If the bill or schedule cannot be updated.
     * @throws Throwable If a model listener fails.
     */
    private function recordPayment(
        GameBridgeOperation $command,
        HouseRentAttempt $attempt,
        HouseRentBill $bill,
        GameHouse $house,
    ): void {
        $receipt = $command->result_payload;
        $date = filter_var($receipt['paidUntil'] ?? null, FILTER_VALIDATE_INT);
        if ($date === false || $date <= 0 || ($receipt['amount'] ?? null) !== (string) $bill->amount
            || ($receipt['houseId'] ?? null) !== $house->external_id
            || ($receipt['playerId'] ?? null) !== $attempt->payer_id) {
            throw new GameBridgeException('House rent receipt does not match the recorded charge.');
        }
        $bill->update(['state' => 'paid', 'active_house_id' => null, 'next_attempt_at' => null]);
        if ($bill->ownership_key === $this->payers->getOwnershipKey($house)) {
            $house->update(['next_rent_at' => $date]);
        }
    }

    /**
     * Count only an authoritative rejection by the game bank.
     *
     * @throws QueryException If the rejection or outstanding warning cannot be recorded.
     * @throws Throwable If a model listener fails.
     */
    private function recordArrears(HouseRentBill $bill, HouseRentAttempt $attempt, ?int $nextAttemptAt): void
    {
        $failures = $bill->failures + 1;
        $bill->update(['state' => 'overdue', 'failures' => $failures,
            'protected_until' => $bill->protected_until ?? time() + $bill->grace_seconds,
            'next_attempt_at' => $failures < $bill->maximum_attempts
                ? ($nextAttemptAt ?? time() + $bill->retry_seconds) : null]);
        if ($attempt->public_user_id !== null) {
            $attempt->update(['mail_eligible' => true]);
        }
    }
}
