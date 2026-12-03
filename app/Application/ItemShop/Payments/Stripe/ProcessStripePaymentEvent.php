<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Application\ItemShop\Payments\ReconcilePointPayment;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\ItemShop\ShopPointPaymentEvent;
use Illuminate\Support\Facades\Cache;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ProcessStripePaymentEvent
{
    private const int EVENT_LOCK_SECONDS = 300;

    private const int MAX_UNLINKED_ATTEMPTS = 11;

    private const int MAX_RETRY_DELAY_MINUTES = 360;

    private const int MAX_RETRY_EXPONENT = 9;

    public function __construct(
        private ReceiveStripePaymentEvent $events,
        private ReconcilePointPayment $reconcile,
    ) {}

    /** Replay a stored event without requiring Stripe to redeliver the original body. */
    public function run(int $id): void
    {
        Cache::lock('shop-point-event:'.$id, self::EVENT_LOCK_SECONDS)->get(function () use ($id): void {
            $event = ShopPointPaymentEvent::query()
                ->where('gateway', ShopPointPayment::STRIPE_GATEWAY)->whereNotNull('provider_event_id')
                ->whereNotNull('next_attempt_at')->find($id);
            if ($event !== null) {
                $this->process($event);
            }
        });
    }

    /** Associate early events once Checkout binds the purchase's payment identifiers. */
    private function process(ShopPointPaymentEvent $event): void
    {
        $payment = $event->shop_point_payment_id === null
            ? $this->events->find(
                $event->mode, $event->provider_session_id, $event->provider_payment_id, $event->provider_charge_id,
            )
            : ShopPointPayment::query()->forGateway(ShopPointPayment::STRIPE_GATEWAY)
                ->find($event->shop_point_payment_id);
        if ($payment === null) {
            if ($event->attempts >= self::MAX_UNLINKED_ATTEMPTS) {
                $event->update(['result_code' => 'payment_not_linked', 'next_attempt_at' => null]);

                return;
            }
            $this->retry($event, 'payment_not_linked');

            return;
        }

        $event->update(['shop_point_payment_id' => $payment->id]);
        if ($event->provider_session_id !== null) {
            ShopPointPayment::query()->whereKey($payment->id)->whereNull('provider_session_id')
                ->update(['provider_session_id' => $event->provider_session_id]);
        }

        if ($this->reconcile->run($payment->id)) {
            $event->update(['result_code' => 'processed', 'next_attempt_at' => null]);

            return;
        }

        $this->retry($event, 'reconciliation_pending');
    }

    /** Record a bounded backoff and eventually dismiss unrelated, unlinked Stripe events. */
    private function retry(ShopPointPaymentEvent $event, string $code): void
    {
        $attempt = $event->attempts + 1;
        $delay = min(self::MAX_RETRY_DELAY_MINUTES, 2 ** min($attempt, self::MAX_RETRY_EXPONENT));
        $event->update([
            'attempts' => $attempt,
            'result_code' => $code,
            'next_attempt_at' => now()->addMinutes($delay),
        ]);
    }
}
