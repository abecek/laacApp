<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Application\Localization\PublicLocaleRegistry;
use App\Models\ItemShop\ShopPointPack;
use Illuminate\Support\Collection;

/**
 * @phpstan-type CheckoutPack array{
 *     offer: PointPackOffer,
 *     gateways: non-empty-array<string, PointPaymentGateway>,
 * }
 */
final readonly class PointPackOffers
{
    public function __construct(private PublicLocaleRegistry $locales) {}

    /**
     * List priced packs along with the available gateways that accept their quotes.
     *
     * @param  array<string, PointPaymentGateway>  $gateways
     * @return Collection<int, CheckoutPack>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function getCheckoutPacks(?string $country, string $locale, array $gateways): Collection
    {
        return ShopPointPack::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (ShopPointPack $pack) use ($country, $locale, $gateways): array {
                $offer = $this->getOffer($pack, $country, $locale);
                $supported = array_filter(
                    $gateways,
                    fn (PointPaymentGateway $gateway): bool => $gateway->supportsQuote($offer->amount, $offer->currency),
                );

                return ['offer' => $offer, 'gateways' => $supported];
            })
            ->filter(fn (array $pack): bool => $pack['gateways'] !== []);
    }

    /** Use the public locale for text and the buyer's profile country for the monetary quote. */
    public function getOffer(ShopPointPack $pack, ?string $country, string $locale): PointPackOffer
    {
        [$amount, $currency] = $this->getPriceForCountry($pack, $country);

        return new PointPackOffer(
            $pack->id,
            $this->getTranslation($pack, $locale, 'name') ?? $pack->name,
            $this->getTranslation($pack, $locale, 'description') ?? $pack->description,
            $pack->points,
            $amount,
            $currency,
        );
    }

    /** @return array{int, string} */
    private function getPriceForCountry(ShopPointPack $pack, ?string $country): array
    {
        if ($country !== null && $country !== '') {
            $country = strtoupper($country);
            foreach ($pack->regional_prices ?? [] as $price) {
                if (in_array($country, $price['countries'], true)) {
                    return [$price['amount'], $price['currency']];
                }
            }
        }

        return [$pack->amount, $pack->currency];
    }

    /** Prefer the requested language, then the configured fallback and primary languages. */
    private function getTranslation(ShopPointPack $pack, string $locale, string $field): ?string
    {
        foreach (array_unique([$locale, $this->locales->fallback(), $this->locales->default()]) as $candidate) {
            $value = $pack->translations[$candidate][$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
