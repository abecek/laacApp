<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Models\ItemShop\ShopPointPayment;

interface PointPaymentGateway
{
    /** Stable identifier persisted with every purchase. */
    public function getKey(): string;

    public function getLabel(): string;

    /** Environment used for new purchases. Existing ones retain their original environment. */
    public function getMode(): string;

    public function isCheckoutAvailable(): bool;

    /** Check whether this provider accepts the quote's currency and minor-unit amount. */
    public function supportsQuote(int $amount, string $currency): bool;

    public function isConfigured(string $mode): bool;

    public function usesWallet(string $mode): bool;

    /** Check whether the provider still accepts a new session for this purchase's expiration. */
    public function canRecoverCheckout(ShopPointPayment $payment): bool;

    /**
     * Create or retrieve a hosted checkout session using the purchase's immutable data and idempotency key.
     *
     * @return array{id:string,url:string|null}
     *
     * @throws PaymentGatewayException If the provider cannot supply a session.
     */
    public function checkout(ShopPointPayment $payment): array;

    /**
     * Verify the original payment and return normalized state for wallet settlement.
     *
     * @throws PaymentGatewayException If the provider cannot supply a verified status.
     */
    public function inspect(ShopPointPayment $payment): PointPaymentSnapshot;

    /** Report a blocked settlement to the provider's operational log. */
    public function reportSettlementBlocked(ShopPointPayment $payment, string $code): void;
}
