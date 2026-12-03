<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Application\ItemShop\ShopPoints;
use App\Domain\ItemShop\GatewayDisputeStatus;
use App\Domain\ItemShop\GatewayPaymentStatus;
use App\Domain\ItemShop\PointPaymentState;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettlePointPayment
{
    private const int PENDING_RECHECK_MINUTES = 5;

    private const int DISPUTE_RECHECK_HOURS = 6;

    private const int REVIEW_RECHECK_HOURS = 1;

    public function __construct(
        private DatabaseManager $database,
        private ShopPoints $points,
        private PointPaymentJournal $journal,
    ) {}

    /** Apply confirmed provider state with the same account lock used by Item Shop purchases. */
    public function apply(ShopPointPayment $payment, PointPaymentSnapshot $snapshot): void
    {
        $this->database->connection('app')->transaction(function () use ($payment, $snapshot): void {
            $buyer = User::query()->lockForUpdate()->find($payment->user_id);
            $payment = ShopPointPayment::query()
                ->lockForUpdate()->findOrFail($payment->id);
            if (! $snapshot->matchesPayment($payment)) {
                $this->save($payment, PointPaymentState::Review, 'gateway_mismatch', $payment->purchase_hold);

                return;
            }

            if ($snapshot->status === GatewayPaymentStatus::Paid) {
                $payment->provider_payment_id = $snapshot->providerPaymentId;
                $payment->provider_charge_id = $snapshot->providerChargeId;
                $payment->refunded_amount = $snapshot->reversal->refundAmount;
                $this->settlePaid($payment, $snapshot->reversal, $buyer?->id);
            } elseif ($payment->credited_at === null && $snapshot->status === GatewayPaymentStatus::Expired) {
                $this->save($payment, PointPaymentState::Expired, 'session_expired');
            } elseif ($payment->credited_at === null) {
                $this->save($payment, PointPaymentState::Pending);
            }
        }, 3);
    }

    /** Apply the confirmed cumulative partial refund after an administrator reviews it. */
    public function approvePartial(string $id, int $adminId, string $note, int $refundAmount): void
    {
        $payment = ShopPointPayment::query()->findOrFail($id);
        $this->database->connection('app')->transaction(function () use ($payment, $adminId, $note, $refundAmount): void {
            $buyer = User::query()->lockForUpdate()->find($payment->user_id);
            $payment = ShopPointPayment::query()
                ->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($payment->result_code, ['partial_refund', 'partial_refund_balance'], true)
                || $payment->refunded_amount !== $refundAmount
                || $payment->credited_at === null || $refundAmount < 1 || $refundAmount >= $payment->amount) {
                throw ValidationException::withMessages(['payment' => __('The payment has changed. Reconcile it again.')]);
            }

            $points = intdiv($payment->points * $refundAmount, $payment->amount);
            if (! $this->reversePoints($payment, $buyer?->id, $points)) {
                $this->save($payment, PointPaymentState::Review, 'partial_refund_balance', $buyer !== null);

                return;
            }

            $payment->reviewed_refund_amount = $refundAmount;
            $this->save($payment, PointPaymentState::Credited, 'partial_refund_reviewed');
            $this->journal->record($payment, 'partial_refund_approved', null, $adminId, $note);
        }, 3);
    }

    /** Account for reversed payments before crediting a newly discovered successful payment. */
    private function settlePaid(ShopPointPayment $payment, PointPaymentReversal $reversal, ?int $buyerId): void
    {
        if ($reversal->dispute === GatewayDisputeStatus::Lost || $reversal->refundAmount >= $payment->amount) {
            $code = $reversal->dispute === GatewayDisputeStatus::Lost ? 'dispute_lost' : 'full_refund';
            $this->settleFullReversal($payment, $buyerId, $code);

            return;
        }

        if ($reversal->dispute === GatewayDisputeStatus::Open) {
            $this->save($payment, PointPaymentState::Disputed, 'dispute_open', $payment->uses_wallet);

            return;
        }

        if ($payment->reversed_at !== null) {
            $code = $reversal->dispute === GatewayDisputeStatus::Won
                ? RestoreWonPointPayment::REVIEW_CODE : 'reversed_payment_changed';
            $this->save($payment, PointPaymentState::Review, $code, $payment->uses_wallet);

            return;
        }

        if ($payment->credited_at === null && ! $this->credit($payment, $buyerId)) {
            return;
        }

        $this->markCreditOutcome($payment, $reversal->refundAmount);
    }

    /** Keep cumulative partial refunds visible until a reviewer approves their point debit. */
    private function markCreditOutcome(ShopPointPayment $payment, int $refunded): void
    {
        if ($refunded > $payment->reviewed_refund_amount) {
            $short = $payment->result_code === 'partial_refund_balance';
            $this->save($payment, PointPaymentState::Review, $short ? 'partial_refund_balance' : 'partial_refund', $short);

            return;
        }

        $code = $payment->reviewed_refund_amount > 0 ? 'partial_refund_reviewed' : null;
        $this->save($payment, PointPaymentState::Credited, $code);
    }

    /** Finish a confirmed full reversal, or hold new purchases while the wallet cannot cover it. */
    private function settleFullReversal(ShopPointPayment $payment, ?int $buyerId, string $code): void
    {
        if ($payment->credited_at !== null && ! $this->reversePoints($payment, $buyerId, $payment->points)) {
            $this->save($payment, PointPaymentState::Review, 'reversal_balance', true);

            return;
        }

        $payment->reversed_at ??= now();
        $this->save($payment, PointPaymentState::Refunded, $code);
    }

    /** Write the credit and payment timestamp atomically. Sandbox can use its own payment ledger. */
    private function credit(ShopPointPayment $payment, ?int $buyerId): bool
    {
        if ($buyerId === null) {
            $this->save($payment, PointPaymentState::Review, 'account_missing');

            return false;
        }

        if ($payment->uses_wallet) {
            try {
                $this->points->record($buyerId, 'top_up', $payment->points, 0, paymentId: $payment->id);
            } catch (ValidationException) {
                $this->save($payment, PointPaymentState::Review, 'wallet_limit');

                return false;
            }
        }

        $payment->credited_at = now();

        return true;
    }

    /** Debit only the outstanding difference and preserve existing reservations. */
    private function reversePoints(ShopPointPayment $payment, ?int $buyerId, int $target): bool
    {
        $remaining = $target - $payment->reversed_points;
        if ($payment->uses_wallet && $remaining > 0) {
            if ($buyerId === null) {
                return false;
            }

            try {
                $this->points->record(
                    $buyerId,
                    'top_up_reversal',
                    -$remaining,
                    0,
                    paymentId: $payment->id,
                    paymentRevision: null,
                );
            } catch (ValidationException) {
                return false;
            }
        }

        $payment->reversed_points = max($target, $payment->reversed_points);

        return true;
    }

    /**
     * Persist the outcome and log meaningful transitions, independent of the delivery source.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The hold is an explicit part of the persisted outcome.
     */
    private function save(
        ShopPointPayment $payment,
        PointPaymentState $state,
        ?string $code = null,
        bool $hold = false,
    ): void {
        $payment->state = $state;
        $payment->result_code = $code;
        $payment->purchase_hold = $hold && $payment->user_id !== null;
        $payment->check_failures = 0;
        $payment->next_check_at = match ($state) {
            PointPaymentState::Pending => now()->addMinutes(self::PENDING_RECHECK_MINUTES),
            PointPaymentState::Disputed => now()->addHours(self::DISPUTE_RECHECK_HOURS),
            PointPaymentState::Review => in_array($code, ['reversal_balance', 'wallet_limit'], true)
                ? now()->addHours(self::REVIEW_RECHECK_HOURS) : null,
            default => null,
        };
        $log = $payment->isDirty(['state', 'result_code', 'purchase_hold', 'credited_at', 'reversed_points']);
        $payment->save();
        if ($log) {
            $this->journal->record($payment, 'payment_'.$state->value, $code);
        }
    }
}
