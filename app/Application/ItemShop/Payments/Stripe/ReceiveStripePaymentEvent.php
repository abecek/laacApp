<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Models\ItemShop\ShopPointPayment;
use App\Models\ItemShop\ShopPointPaymentEvent;
use Illuminate\Database\Eloquent\Builder;
use Stripe\Event;
use Stripe\StripeObject;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ReceiveStripePaymentEvent
{
    public function __construct(private StripeOperationsLogger $logger) {}

    /** Persist only the verified identifiers needed for replay and reconciliation. */
    public function receive(string $mode, Event $event): ?ShopPointPaymentEvent
    {
        $object = $event->data->object;
        $session = $this->getSessionId($event->type, $object);
        $intent = $this->getIntentId($event->type, $object);
        $charge = $this->getChargeId($event->type, $object);
        if ($session === null && $intent === null && $charge === null) {
            return null;
        }

        $payment = $this->find($mode, $session, $intent, $charge);
        if ($payment === null && ($session !== null || $this->isIntentEvent($event->type))) {
            $reference = $object->metadata->laac_point_payment ?? null;
            if (! is_string($reference)) {
                return null;
            }
            $payment = ShopPointPayment::query()->forGateway(ShopPointPayment::STRIPE_GATEWAY)
                ->where('mode', $mode)->find($reference);
        }

        $receipt = ShopPointPaymentEvent::query()->firstOrCreate(
            [
                'gateway' => ShopPointPayment::STRIPE_GATEWAY,
                'mode' => $mode,
                'provider_event_id' => $event->id,
            ],
            [
                'shop_point_payment_id' => $payment?->id,
                'type' => $event->type,
                'provider_session_id' => $session,
                'provider_payment_id' => $intent,
                'provider_charge_id' => $charge,
                'next_attempt_at' => now(),
                'provider_code' => $this->getFailureCode($event->type, $object),
            ],
        );
        $this->logger->recordProviderFailure($receipt);

        return $receipt;
    }

    /** Find a known purchase by its provider identifiers within one Stripe environment. */
    public function find(string $mode, ?string $session, ?string $intent, ?string $charge): ?ShopPointPayment
    {
        if ($session === null && $intent === null && $charge === null) {
            return null;
        }

        return ShopPointPayment::query()->forGateway(ShopPointPayment::STRIPE_GATEWAY)->where('mode', $mode)
            ->where(function (Builder $query) use ($session, $intent, $charge): void {
                $query->when($session !== null, fn (Builder $match) => $match->orWhere('provider_session_id', $session));
                $query->when($intent !== null, fn (Builder $match) => $match->orWhere('provider_payment_id', $intent));
                $query->when($charge !== null, fn (Builder $match) => $match->orWhere('provider_charge_id', $charge));
            })->first();
    }

    /** Only Checkout session events can supply a Checkout session ID. */
    private function getSessionId(string $type, StripeObject $object): ?string
    {
        return match ($type) {
            'checkout.session.completed', 'checkout.session.expired', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed' => (string) $object->id,
            default => null,
        };
    }

    /** Resolve Stripe's payment intent reference on supported objects. */
    private function getIntentId(string $type, StripeObject $object): ?string
    {
        if ($this->isIntentEvent($type)) {
            return (string) $object->id;
        }

        if ($this->getSessionId($type, $object) === null && $this->getChargeId($type, $object) === null) {
            return null;
        }

        return is_string($object->payment_intent ?? null) ? $object->payment_intent : null;
    }

    /** Record a Stripe error code while keeping the message and payment data out of LAAC. */
    private function getFailureCode(string $type, StripeObject $object): ?string
    {
        $code = $type === 'payment_intent.payment_failed' ? ($object->last_payment_error->code ?? null) : null;

        return is_string($code) && preg_match('/^[a-z0-9_]{1,64}$/D', $code) ? $code : null;
    }

    /** Handle both completed and declined card attempts against a Checkout session. */
    private function isIntentEvent(string $type): bool
    {
        return in_array($type, ['payment_intent.succeeded', 'payment_intent.payment_failed'], true);
    }

    /** Refunds and disputes can arrive before LAAC knows the payment intent. */
    private function getChargeId(string $type, StripeObject $object): ?string
    {
        return match ($type) {
            'charge.refunded' => (string) $object->id,
            'refund.created', 'refund.updated', 'refund.failed',
            'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
            'charge.dispute.funds_withdrawn', 'charge.dispute.funds_reinstated' => is_string($object->charge ?? null) ? $object->charge : null,
            default => null,
        };
    }
}
