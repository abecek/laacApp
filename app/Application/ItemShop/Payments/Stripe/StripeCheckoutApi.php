<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Application\ItemShop\Payments\PointPaymentSnapshot;
use App\Models\ItemShop\ShopPointPayment;
use Stripe\Exception\ApiErrorException;

interface StripeCheckoutApi
{
    /**
     * Create or recover the hosted Checkout session for the immutable local purchase.
     *
     * @return array{id:string,url:string|null}
     *
     * @throws ApiErrorException When Stripe cannot create or retrieve the session.
     */
    public function checkout(ShopPointPayment $payment): array;

    /**
     * Read payment, refund and dispute state from Stripe using the purchase's original mode.
     *
     * @throws ApiErrorException When Stripe cannot retrieve settlement state.
     */
    public function inspect(ShopPointPayment $payment): PointPaymentSnapshot;
}
