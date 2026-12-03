<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Application\ItemShop\Payments\PaymentGatewayException;
use App\Application\ItemShop\Payments\PointPackCurrencies;
use App\Application\ItemShop\Payments\PointPaymentGateway;
use App\Application\ItemShop\Payments\PointPaymentSnapshot;
use App\Models\ItemShop\ShopPointPayment;
use Stripe\Exception\ApiErrorException;

final readonly class StripePaymentGateway implements PointPaymentGateway
{
    public function __construct(
        private StripePaymentConfiguration $configuration,
        private StripeCheckoutApi $api,
        private StripePaymentJournal $journal,
        private StripeOperationsLogger $logger,
    ) {}

    public function getKey(): string
    {
        return ShopPointPayment::STRIPE_GATEWAY;
    }

    public function getLabel(): string
    {
        return 'Stripe';
    }

    public function getMode(): string
    {
        return $this->configuration->getMode();
    }

    public function isCheckoutAvailable(): bool
    {
        return $this->configuration->isCheckoutAvailable();
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") Use the point pack catalog's supported Stripe currencies. */
    public function supportsQuote(int $amount, string $currency): bool
    {
        return isset(PointPackCurrencies::getOptions()[$currency])
            && $amount >= PointPackCurrencies::getMinimumAmount($currency);
    }

    public function isConfigured(string $mode): bool
    {
        return $this->configuration->isConfigured($mode);
    }

    public function usesWallet(string $mode): bool
    {
        return $mode === 'live' || $this->configuration->isSandboxWalletEnabled();
    }

    /** Stripe requires a fresh session's expiration to be at least 30 minutes ahead. */
    public function canRecoverCheckout(ShopPointPayment $payment): bool
    {
        return $payment->checkout_expires_at->greaterThanOrEqualTo(now()->addMinutes(31));
    }

    public function checkout(ShopPointPayment $payment): array
    {
        try {
            return $this->api->checkout($payment);
        } catch (ApiErrorException $failure) {
            $this->journal->recordApiFailure($payment, 'checkout_unavailable', $failure);

            throw new PaymentGatewayException('The payment gateway could not open checkout.');
        }
    }

    public function inspect(ShopPointPayment $payment): PointPaymentSnapshot
    {
        try {
            return $this->api->inspect($payment);
        } catch (ApiErrorException $failure) {
            $this->journal->recordApiFailure($payment, 'reconciliation_deferred', $failure);

            throw new PaymentGatewayException('The payment gateway could not verify the purchase.');
        }
    }

    public function reportSettlementBlocked(ShopPointPayment $payment, string $code): void
    {
        $this->logger->settlementBlocked($payment, $code);
    }
}
