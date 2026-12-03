<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use RuntimeException;

/** A provider operation failed and can be retried from the persisted purchase. */
final class PaymentGatewayException extends RuntimeException {}
