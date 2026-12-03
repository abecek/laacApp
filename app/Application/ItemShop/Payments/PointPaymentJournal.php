<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Models\ItemShop\ShopPointPayment;

final readonly class PointPaymentJournal
{
    public function __construct(private PointPaymentGateways $gateways) {}

    /** Append a local audit entry without including any provider payload or exception message. */
    public function record(
        ShopPointPayment $payment,
        string $type,
        ?string $code = null,
        ?int $adminId = null,
        ?string $note = null,
    ): void {
        $payment->events()->create([
            'gateway' => $payment->gateway,
            'mode' => $payment->mode,
            'type' => $type,
            'result_code' => $code,
            'admin_user_id' => $adminId,
            'note' => $note,
        ]);

        if (in_array($code, [
            'gateway_configuration_unavailable', 'gateway_mismatch',
            'account_missing', 'wallet_limit', 'reversal_balance', 'partial_refund_balance', 'reversed_payment_changed',
            RestoreWonPointPayment::REVIEW_CODE,
        ], true)) {
            $payment->getConnection()->afterCommit(
                fn () => $this->gateways->get($payment->gateway)?->reportSettlementBlocked($payment, $code),
            );
        }
    }
}
