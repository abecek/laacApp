<?php

declare(strict_types=1);

namespace App\Infrastructure\ItemShop\Stripe;

use App\Application\ItemShop\Payments\PointPaymentReversal;
use App\Application\ItemShop\Payments\PointPaymentSnapshot;
use App\Application\ItemShop\Payments\Stripe\StripeCheckoutApi;
use App\Application\ItemShop\Payments\Stripe\StripePaymentConfiguration;
use App\Domain\ItemShop\GatewayDisputeStatus;
use App\Domain\ItemShop\GatewayPaymentStatus;
use App\Models\ItemShop\ShopPointPayment;
use Stripe\Charge;
use Stripe\Checkout\Session;
use Stripe\Dispute;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

final readonly class StripeCheckoutClient implements StripeCheckoutApi
{
    public function __construct(private StripePaymentConfiguration $configuration) {}

    /** Create Checkout with a stable request body so a timed-out request can be retried safely. */
    public function checkout(ShopPointPayment $payment): array
    {
        $sessions = $this->client($payment)->checkout->sessions;
        $session = $payment->provider_session_id === null
            ? $this->createSession($payment) : $sessions->retrieve($payment->provider_session_id);

        return ['id' => $session->id, 'url' => $session->status === Session::STATUS_OPEN ? $session->url : null];
    }

    /** Keep all retried Stripe parameters derived from the permanent purchase snapshot. */
    private function createSession(ShopPointPayment $payment): Session
    {
        $metadata = ['laac_point_payment' => $payment->id];
        $product = ['name' => $payment->pack_name];
        if (filled($payment->pack_description)) {
            $product['description'] = $payment->pack_description;
        }
        $pricing = $payment->fixed_currency ? ['adaptive_pricing' => ['enabled' => false]] : [];

        return $this->client($payment)->checkout->sessions->create([
            ...$pricing,
            'mode' => 'payment',
            'allowed_payment_method_types' => ['card'],
            'client_reference_id' => $payment->id,
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'line_items' => [[
                'price_data' => [
                    'currency' => $payment->currency,
                    'unit_amount' => $payment->amount,
                    'product_data' => $product,
                ],
                'quantity' => 1,
            ]],
            'success_url' => $payment->return_url,
            'cancel_url' => $payment->return_url.'&checkout=cancelled',
            'expires_at' => $payment->checkout_expires_at->timestamp,
        ], ['idempotency_key' => 'laac-point-payment-'.$payment->id]);
    }

    /** Resolve canonical state, including confirmed refunds and disputes, independently of event delivery order. */
    public function inspect(ShopPointPayment $payment): PointPaymentSnapshot
    {
        $client = $this->client($payment);
        $session = $client->checkout->sessions->retrieve(
            (string) $payment->provider_session_id,
            ['expand' => ['payment_intent.latest_charge']],
        );
        $intent = $session->payment_intent instanceof PaymentIntent ? $session->payment_intent : null;
        $charge = $intent?->latest_charge instanceof Charge ? $intent->latest_charge : null;
        $reportedPaid = $session->payment_status === Session::PAYMENT_STATUS_PAID;
        $reversal = $charge === null || ! $reportedPaid
            ? new PointPaymentReversal(0)
            : new PointPaymentReversal($this->getRefundedAmount($client, $charge), $this->getDispute($client, $charge));

        $captureMatches = $this->isMatchingCapture($payment, $intent, $charge);
        $status = match (true) {
            $reportedPaid && $captureMatches => GatewayPaymentStatus::Paid,
            $session->status === Session::STATUS_EXPIRED => GatewayPaymentStatus::Expired,
            default => GatewayPaymentStatus::Pending,
        };

        return new PointPaymentSnapshot(
            (string) $session->client_reference_id,
            ShopPointPayment::STRIPE_GATEWAY,
            $session->livemode ? 'live' : 'sandbox',
            $reportedPaid && ! $captureMatches ? null : $session->amount_total,
            $session->currency,
            $status,
            $intent?->id,
            $charge?->id,
            $reversal,
        );
    }

    /** Require the Checkout intent and its captured charge to represent the exact purchase amount. */
    private function isMatchingCapture(ShopPointPayment $payment, ?PaymentIntent $intent, ?Charge $charge): bool
    {
        return $intent?->status === PaymentIntent::STATUS_SUCCEEDED
            && $intent->amount_received === $payment->amount
            && $intent->currency === $payment->currency
            && $charge?->paid === true && $charge->captured;
    }

    /** Sum confirmed refunds without counting pending or failed refunds. */
    private function getRefundedAmount(StripeClient $client, Charge $charge): int
    {
        $amount = 0;
        if ($charge->amount_refunded > 0) {
            foreach ($client->refunds->all(['charge' => $charge->id, 'limit' => 100])->autoPagingIterator() as $refund) {
                if ($refund->status === Refund::STATUS_SUCCEEDED) {
                    $amount += $refund->amount;
                }
            }
        }

        return $amount;
    }

    /** Treat unresolved losses and open disputes as higher priority than earlier wins. */
    private function getDispute(StripeClient $client, Charge $charge): ?GatewayDisputeStatus
    {
        if (! $charge->disputed) {
            return null;
        }

        $open = false;
        $won = false;
        foreach ($client->disputes->all(['charge' => $charge->id, 'limit' => 100])->autoPagingIterator() as $dispute) {
            if ($dispute->status === Dispute::STATUS_LOST) {
                return GatewayDisputeStatus::Lost;
            }

            $won = $won || $dispute->status === Dispute::STATUS_WON;
            $open = $open || in_array($dispute->status, [
                Dispute::STATUS_NEEDS_RESPONSE,
                Dispute::STATUS_UNDER_REVIEW,
                Dispute::STATUS_WARNING_NEEDS_RESPONSE,
                Dispute::STATUS_WARNING_UNDER_REVIEW,
            ], true);
        }

        return $open ? GatewayDisputeStatus::Open : ($won ? GatewayDisputeStatus::Won : null);
    }

    /** Use the credentials selected when the payment started. */
    private function client(ShopPointPayment $payment): StripeClient
    {
        return new StripeClient($this->configuration->getApiKey($payment->mode));
    }
}
