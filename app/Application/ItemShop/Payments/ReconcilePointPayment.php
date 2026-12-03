<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Domain\ItemShop\PointPaymentState;
use App\Models\ItemShop\ShopPointPayment;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ReconcilePointPayment
{
    private const int PAYMENT_LOCK_SECONDS = 300;

    private const int PUBLIC_REFRESH_COOLDOWN_SECONDS = 15;

    private const int MAX_RETRY_DELAY_MINUTES = 360;

    private const int MAX_RETRY_EXPONENT = 9;

    public function __construct(
        private PointPaymentGateways $gateways,
        private StartPointCheckout $checkout,
        private SettlePointPayment $settlement,
        private RestoreWonPointPayment $restoration,
        private PointPaymentJournal $journal,
    ) {}

    /** Serialize provider reads with state application and indicate whether reconciliation completed. */
    public function run(string $id): bool
    {
        return $this->underLock($id, fn (): bool => $this->process(
            ShopPointPayment::query()->findOrFail($id),
            $this->settlement->apply(...),
        ));
    }

    /**
     * Verify the original payment again within the same lock used by background reconciliation.
     *
     * @throws ValidationException When the provider changed the payment or the wallet rejects the credit.
     */
    public function restoreWonDispute(string $id, int $adminId, string $note): bool
    {
        return $this->underLock($id, function () use ($id, $adminId, $note): bool {
            $payment = ShopPointPayment::query()->findOrFail($id);
            if ($payment->result_code !== RestoreWonPointPayment::REVIEW_CODE || $payment->provider_session_id === null) {
                throw ValidationException::withMessages([
                    'payment' => __('The payment has changed. Reconcile it again.'),
                ]);
            }

            return $this->process($payment, function (
                ShopPointPayment $payment,
                PointPaymentSnapshot $snapshot,
            ) use ($adminId, $note): void {
                $this->restoration->apply($payment, $snapshot, $adminId, $note);
            });
        });
    }

    /** Check an owned Checkout return even when webhook delivery or the worker is delayed. */
    public function refreshPendingStatus(ShopPointPayment $payment): void
    {
        if ($payment->state !== PointPaymentState::Pending || $payment->provider_session_id === null
            || $this->gateways->get($payment->gateway) === null
            || ! Cache::add(
                'shop-point-payment:public-refresh:'.$payment->id,
                true,
                self::PUBLIC_REFRESH_COOLDOWN_SECONDS,
            )) {
            return;
        }

        $this->run($payment->id);
        $payment->refresh();
    }

    /** @param Closure(): bool $callback */
    private function underLock(string $id, Closure $callback): bool
    {
        return Cache::lock('shop-point-payment:'.$id, self::PAYMENT_LOCK_SECONDS)->get($callback) === true;
    }

    /**
     * Recover timed-out checkout and query the provider used for the original purchase.
     *
     * @param  Closure(ShopPointPayment, PointPaymentSnapshot): void  $apply
     */
    private function process(ShopPointPayment $payment, Closure $apply): bool
    {
        $gateway = $this->gateways->get($payment->gateway);
        if ($gateway === null) {
            return false;
        }

        if (! $gateway->isConfigured($payment->mode)) {
            $this->defer($payment, 'gateway_configuration_unavailable');

            return false;
        }

        try {
            if ($payment->provider_session_id === null) {
                if ($payment->checkout_expires_at->isPast()) {
                    $payment->update([
                        'state' => PointPaymentState::Expired,
                        'result_code' => 'session_not_created',
                        'next_check_at' => null,
                    ]);
                    $this->journal->record($payment, 'payment_expired', 'session_not_created');

                    return true;
                }

                if (! $gateway->canRecoverCheckout($payment)) {
                    $payment->update(['next_check_at' => $payment->checkout_expires_at]);

                    return false;
                }

                $this->checkout->ensureSession($payment, $gateway);
                $payment->refresh();
            }

            $apply($payment, $gateway->inspect($payment));

            return true;
        } catch (PaymentGatewayException) {
            $this->defer($payment);

            return false;
        }
    }

    /** Bound retries and retain a sanitized failure trail for administrators. */
    private function defer(ShopPointPayment $payment, ?string $code = null): void
    {
        $attempt = $payment->check_failures + 1;
        $delay = min(self::MAX_RETRY_DELAY_MINUTES, 2 ** min($attempt, self::MAX_RETRY_EXPONENT));
        $payment->update(['next_check_at' => now()->addMinutes($delay), 'check_failures' => $attempt]);
        if ($code !== null) {
            $this->journal->record($payment, 'reconciliation_deferred', $code);
        }
    }
}
