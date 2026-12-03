<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Domain\ItemShop\GatewayDisputeStatus;

final readonly class PointPaymentReversal
{
    /** Confirmed refunds are summed. A lost dispute takes precedence over an outstanding one. */
    public function __construct(public int $refundAmount, public ?GatewayDisputeStatus $dispute = null) {}
}
