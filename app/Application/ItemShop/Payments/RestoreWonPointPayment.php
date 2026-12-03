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
final readonly class RestoreWonPointPayment
{
    public const string REVIEW_CODE = 'dispute_won_after_reversal';

    public function __construct(
        private DatabaseManager $database,
        private ShopPoints $points,
        private PointPaymentJournal $journal,
    ) {}

    /**
     * Restore the paid portion of the pack after an administrator confirms a provider's late win.
     *
     * @throws ValidationException When the provider changed the payment or the wallet cannot accept the credit.
     */
    public function apply(
        ShopPointPayment $payment,
        PointPaymentSnapshot $snapshot,
        int $adminId,
        string $note,
    ): void {
        $this->database->connection('app')->transaction(function () use ($payment, $snapshot, $adminId, $note): void {
            $buyer = User::query()->lockForUpdate()->find($payment->user_id);
            $payment = ShopPointPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $refunded = $snapshot->reversal->refundAmount;
            if ($payment->result_code !== self::REVIEW_CODE || $payment->reversed_at === null
                || $snapshot->status !== GatewayPaymentStatus::Paid
                || $snapshot->reversal->dispute !== GatewayDisputeStatus::Won
                || $refunded >= $payment->amount || ! $snapshot->matchesPayment($payment)) {
                throw ValidationException::withMessages([
                    'payment' => __('The payment has changed. Reconcile it again.'),
                ]);
            }

            $retainedDebit = intdiv($payment->points * $refunded, $payment->amount);
            $previousDebit = $payment->credited_at === null ? $payment->points : $payment->reversed_points;
            $this->restoreWallet($payment, $previousDebit - $retainedDebit, $buyer?->id, $adminId, $note);
            $payment->update([
                'state' => PointPaymentState::Credited,
                'credited_at' => $payment->credited_at ?? now(),
                'reversed_at' => null,
                'refunded_amount' => $refunded,
                'reviewed_refund_amount' => $refunded,
                'reversed_points' => $retainedDebit,
                'purchase_hold' => false,
                'result_code' => $refunded > 0 ? 'partial_refund_reviewed' : null,
                'check_failures' => 0,
                'next_check_at' => null,
            ]);
            $this->journal->record($payment, 'dispute_win_restored', null, $adminId, $note);
        }, 3);
    }

    /** Credit a won dispute without affecting reservations or any other payment's hold. */
    private function restoreWallet(
        ShopPointPayment $payment,
        int $points,
        ?int $buyerId,
        int $adminId,
        string $note,
    ): void {
        if (! $payment->uses_wallet || $points <= 0) {
            return;
        }

        if ($buyerId === null) {
            throw ValidationException::withMessages(['payment' => __('The buyer account is no longer available.')]);
        }

        $this->points->record(
            $buyerId,
            'top_up_restoration',
            $points,
            0,
            adminId: $adminId,
            reason: $note,
            paymentId: $payment->id,
            paymentRevision: null,
        );
    }
}
