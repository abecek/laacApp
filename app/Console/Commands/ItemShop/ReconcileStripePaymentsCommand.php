<?php

declare(strict_types=1);

namespace App\Console\Commands\ItemShop;

use App\Jobs\ItemShop\ProcessPointPaymentJob;
use App\Jobs\ItemShop\Stripe\ProcessStripeWebhookJob;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\ItemShop\ShopPointPaymentEvent;
use Illuminate\Console\Command;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ReconcileStripePaymentsCommand extends Command
{
    protected $signature = 'shop:reconcile-stripe-payments';

    protected $description = 'Queue due Stripe point payments and unprocessed webhook events';

    /** Keep each scheduler pass bounded and allow recovery when the worker restarts. */
    public function handle(): int
    {
        $now = now();
        $events = ShopPointPaymentEvent::query()
            ->where('gateway', ShopPointPayment::STRIPE_GATEWAY)->whereNotNull('provider_event_id')
            ->where('next_attempt_at', '<=', $now)->orderBy('next_attempt_at')->limit(50)->pluck('id');
        $payments = ShopPointPayment::query()->forGateway(ShopPointPayment::STRIPE_GATEWAY)
            ->where('next_check_at', '<=', $now)->orderBy('next_check_at')->limit(50)->pluck('id');

        foreach ($events as $reference) {
            ProcessStripeWebhookJob::dispatch($reference);
        }
        foreach ($payments as $reference) {
            ProcessPointPaymentJob::dispatch($reference);
        }

        return self::SUCCESS;
    }
}
