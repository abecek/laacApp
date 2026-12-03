<?php

declare(strict_types=1);

namespace App\Jobs\ItemShop;

use App\Application\ItemShop\Payments\ReconcilePointPayment;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessPointPaymentJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(public readonly string $reference) {}

    public function uniqueId(): string
    {
        return $this->reference;
    }

    /** Reconcile an existing payment through the gateway saved on the purchase. */
    public function handle(ReconcilePointPayment $payments): void
    {
        $payments->run($this->reference);
    }
}
