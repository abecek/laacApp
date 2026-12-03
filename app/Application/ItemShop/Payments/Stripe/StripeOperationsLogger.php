<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\ItemShop\ShopPointPaymentEvent;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

final class StripeOperationsLogger extends DomainActivityLogger
{
    /** Log an outbound Stripe API error using the sanitized code and request ID saved in the journal. */
    public function apiFailed(
        ShopPointPayment $payment,
        string $operation,
        string $code,
        ?string $requestId,
        ?int $httpStatus,
        ?string $parameter,
    ): void {
        $this->write('stripe.api_failed', [
            'paymentId' => $payment->id,
            'stripeRequestId' => $requestId,
            'mode' => $payment->mode,
            'operation' => $operation,
            'code' => $code,
            'http_status' => $httpStatus,
            'parameter' => $parameter,
        ]);
    }

    /** Log a confirmed provider failure once for each stored, signed Stripe event. */
    public function recordProviderFailure(ShopPointPaymentEvent $event): void
    {
        if ($event->shop_point_payment_id === null || ! $event->wasRecentlyCreated || ! in_array($event->type, [
            'payment_intent.payment_failed', 'checkout.session.async_payment_failed', 'refund.failed',
        ], true)) {
            return;
        }

        $this->write('stripe.provider_failed', [
            'paymentId' => $event->shop_point_payment_id,
            'stripeEventId' => $event->provider_event_id,
            'mode' => $event->mode,
            'event_type' => $event->type,
            'code' => $event->provider_code,
        ], 'warning');
    }

    /** Surface a Stripe purchase that could not be reconciled or requires operator intervention. */
    public function settlementBlocked(ShopPointPayment $payment, string $code): void
    {
        $this->write('stripe.settlement_blocked', [
            'paymentId' => $payment->id,
            'mode' => $payment->mode,
            'code' => $code,
        ]);
    }

    /**
     * Log one rejection per reason and mode each minute without reading unverified request data.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function webhookRejected(string $mode, string $code): void
    {
        try {
            RateLimiter::attempt(
                "stripe-log:{$mode}:{$code}",
                1,
                fn () => $this->write('stripe.webhook_rejected', ['mode' => $mode, 'code' => $code], 'warning'),
                60,
            );
        } catch (RuntimeException) {
            // A logging failure must not change the webhook response.
        }
    }

    /** The receipt stays available for the scheduler when immediate queue dispatch fails. */
    public function webhookDispatchFailed(ShopPointPaymentEvent $event): void
    {
        $this->write('stripe.webhook_dispatch_failed', [
            'paymentId' => $event->shop_point_payment_id,
            'stripeEventId' => $event->provider_event_id,
            'mode' => $event->mode,
        ]);
    }

    /** Record a failed diagnostic without the credential or the remote response. */
    public function connectionTestFailed(string $mode): void
    {
        $this->write('stripe.connection_test_failed', ['mode' => $mode], 'warning');
    }

    protected function channelName(): string
    {
        return 'stripe_operations';
    }

    protected function loggerName(): string
    {
        return 'STRIPE_LOGGER';
    }

    /**
     * Keep an unavailable log sink from changing a payment or webhook result.
     *
     * @param  array<string, int|string|null>  $context
     */
    private function write(string $event, array $context, string $level = 'error'): void
    {
        try {
            match ($level) {
                'warning' => $this->warning($event, $context),
                default => $this->error($event, $context),
            };
        } catch (RuntimeException) {
            // Payment failures and receipts remain in the database journal.
        }
    }
}
