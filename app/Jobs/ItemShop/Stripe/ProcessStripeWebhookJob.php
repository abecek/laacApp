<?php

declare(strict_types=1);

namespace App\Jobs\ItemShop\Stripe;

use App\Application\ItemShop\Payments\Stripe\ProcessStripePaymentEvent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessStripeWebhookJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $reference) {}

    public function uniqueId(): string
    {
        return (string) $this->reference;
    }

    /** Reprocess the verified provider receipt from the durable Stripe inbox. */
    public function handle(ProcessStripePaymentEvent $events): void
    {
        $events->run($this->reference);
    }
}
