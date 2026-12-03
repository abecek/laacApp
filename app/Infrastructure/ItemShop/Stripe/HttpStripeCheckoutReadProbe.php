<?php

declare(strict_types=1);

namespace App\Infrastructure\ItemShop\Stripe;

use App\Application\ItemShop\Payments\Stripe\StripeCheckoutReadProbe;
use App\Application\ItemShop\Payments\Stripe\StripePaymentConfiguration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

final readonly class HttpStripeCheckoutReadProbe implements StripeCheckoutReadProbe
{
    private const int PROBE_CONNECT_TIMEOUT_SECONDS = 3;

    private const int PROBE_TIMEOUT_SECONDS = 5;

    public function __construct(
        private StripePaymentConfiguration $configuration,
        private Factory $http,
    ) {}

    /** Use a bounded read request without retaining or exposing Checkout data. */
    public function canReadCheckoutSessions(string $mode): bool
    {
        try {
            $response = $this->http->withBasicAuth($this->configuration->getApiKey($mode), '')
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(self::PROBE_CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::PROBE_TIMEOUT_SECONDS)
                ->get('https://api.stripe.com/v1/checkout/sessions', ['limit' => 1]);
        } catch (ConnectionException) {
            return false;
        }

        return $response->ok() && $response->json('object') === 'list' && is_array($response->json('data'));
    }
}
