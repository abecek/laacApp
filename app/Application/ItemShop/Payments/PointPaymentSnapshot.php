<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Domain\ItemShop\GatewayPaymentStatus;
use App\Models\ItemShop\ShopPointPayment;

final readonly class PointPaymentSnapshot
{
    /** Verified provider state used to apply a wallet credit or reversal. */
    public function __construct(
        public string $reference,
        public string $gateway,
        public string $mode,
        public ?int $amount,
        public ?string $currency,
        public GatewayPaymentStatus $status,
        public ?string $providerPaymentId,
        public ?string $providerChargeId,
        public PointPaymentReversal $reversal,
    ) {}

    /** Compare permanent references and monetary values before touching the ledger. */
    public function matchesPayment(ShopPointPayment $payment): bool
    {
        $expectedIntent = $payment->provider_payment_id ?? $this->providerPaymentId;
        $expectedCharge = $payment->provider_charge_id ?? $this->providerChargeId;

        return $this->reference === $payment->id
            && $this->gateway === $payment->gateway
            && $this->mode === $payment->mode
            && $this->amount === $payment->amount
            && $this->currency === $payment->currency
            && $this->providerPaymentId === $expectedIntent
            && $this->providerChargeId === $expectedCharge;
    }
}
