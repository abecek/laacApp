<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use LogicException;

final readonly class PointPaymentGateways
{
    /** @var array<string, PointPaymentGateway> */
    private array $gateways;

    /**
     * @param  iterable<PointPaymentGateway>  $adapters
     *
     * @throws LogicException If two adapters use the same persistent identifier.
     */
    public function __construct(iterable $adapters)
    {
        $gateways = [];
        foreach ($adapters as $adapter) {
            $key = $adapter->getKey();
            if (isset($gateways[$key])) {
                throw new LogicException('Duplicate point payment gateway: '.$key);
            }

            $gateways[$key] = $adapter;
        }
        $this->gateways = $gateways;
    }

    /** Find a registered gateway even if it is closed to new purchases. */
    public function get(string $key): ?PointPaymentGateway
    {
        return $this->gateways[$key] ?? null;
    }

    /**
     * Offer configured gateways to a buyer based on their saved profile country.
     *
     * @return array<string, PointPaymentGateway>
     */
    public function getAvailable(?string $country): array
    {
        if (! config('item-shop.enabled')) {
            return [];
        }

        return array_filter(
            $this->gateways,
            fn (PointPaymentGateway $gateway): bool => $gateway->isCheckoutAvailable()
                && $this->isCountryAllowed($gateway->getKey(), $country),
        );
    }

    public function isCheckoutAvailable(?string $country): bool
    {
        return $this->getAvailable($country) !== [];
    }

    /** Empty lists make a gateway available even to buyers without a profile country. */
    public function isCountryAllowed(string $key, ?string $country): bool
    {
        $allowed = config("item-shop.payments.{$key}.countries", []);

        return is_array($allowed)
            && ($allowed === [] || ($country !== null && in_array(strtoupper($country), $allowed, true)));
    }

    /** Prefer live statistics when a registered provider is operating in live mode. */
    public function getReportingMode(): string
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->getMode() === 'live') {
                return 'live';
            }
        }

        return 'sandbox';
    }
}
