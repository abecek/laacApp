<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payments\Stripe;

use App\Application\ItemShop\Payments\Stripe\ReceiveStripePaymentEvent;
use App\Application\ItemShop\Payments\Stripe\StripeOperationsLogger;
use App\Application\ItemShop\Payments\Stripe\StripePaymentConfiguration;
use App\Jobs\ItemShop\Stripe\ProcessStripeWebhookJob;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;
use UnexpectedValueException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class StripePointPaymentWebhookController
{
    /** Verify the unmodified request and persist only the event's safe identifiers before queuing. */
    public function __invoke(
        Request $request,
        string $mode,
        StripePaymentConfiguration $configuration,
        ReceiveStripePaymentEvent $events,
        StripeOperationsLogger $logger,
    ): Response {
        if (! $configuration->hasWebhookSecret($mode)) {
            $logger->webhookRejected($mode, 'webhook_not_configured');
            abort(404);
        }

        try {
            $signature = (string) $request->header('Stripe-Signature');
            $event = Webhook::constructEvent($request->getContent(), $signature, $configuration->getWebhookSecret($mode));
        } catch (SignatureVerificationException) {
            $logger->webhookRejected($mode, 'invalid_signature');

            return response('', 400);
        } catch (UnexpectedValueException) {
            $logger->webhookRejected($mode, 'invalid_event');

            return response('', 400);
        }

        if ($event->livemode !== ($mode === 'live')) {
            $logger->webhookRejected($mode, 'mode_mismatch');
            abort(400);
        }
        $receipt = $events->receive($mode, $event);
        if ($receipt?->next_attempt_at !== null) {
            try {
                ProcessStripeWebhookJob::dispatch($receipt->id);
            } catch (Throwable) {
                $logger->webhookDispatchFailed($receipt);
            }
        }

        return response('', 204);
    }
}
