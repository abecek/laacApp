<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Models\ItemShop\ShopPointPayment;
use Stripe\Exception\ApiErrorException;

final readonly class StripePaymentJournal
{
    public function __construct(private StripeOperationsLogger $logger) {}

    /** Retain Stripe support references without storing API payloads or unstructured provider errors. */
    public function recordApiFailure(ShopPointPayment $payment, string $type, ApiErrorException $failure): void
    {
        $code = $failure->getStripeCode();
        $requestId = $failure->getRequestId();
        $parameter = $failure->getError()?->param;
        $code = is_string($code) && preg_match('/^[a-z0-9_]{1,64}$/D', $code) ? $code : 'stripe_api_error';
        $requestId = is_string($requestId) && preg_match('/^req_[A-Za-z0-9]{1,96}$/D', $requestId) ? $requestId : null;
        $payment->events()->create([
            'gateway' => $payment->gateway,
            'mode' => $payment->mode,
            'type' => $type,
            'result_code' => $code,
            'provider_request_id' => $requestId,
        ]);
        $parameter = is_string($parameter) && preg_match('/\A[a-zA-Z0-9_.\[\]-]{1,120}\z/', $parameter)
            ? $parameter : null;
        $this->logger->apiFailed($payment, $type, $code, $requestId, $failure->getHttpStatus(), $parameter);
    }
}
