<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\Data\HouseAuctionTermsData;
use App\Models\GameHouse\GameHouse;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class FreezeHouseAuctionTerms
{
    public function __construct(
        private Repository $config,
        private ReadHouseAuctionPricing $pricing,
    ) {}

    /**
     * Materialize exact terms once, rather than letting subsequent configuration changes alter auction obligations.
     *
     * @throws InvalidArgumentException If pricing, area, configuration or multiplication is invalid.
     */
    public function freeze(GameHouse $house, ?int $sellerMinimum = null): HouseAuctionTermsData
    {
        if ($house->size <= 0) {
            throw new InvalidArgumentException('House area must be positive before starting an auction.');
        }
        $rate = $sellerMinimum === null ? $this->pricing->getRate($house->town_id) : 0;
        if ($rate > 0 && $house->size > intdiv(PHP_INT_MAX, $rate)) {
            throw new InvalidArgumentException('House auction price exceeds the supported gold amount.');
        }
        $premium = $this->getBooleanConfigValue('premium_required');

        return new HouseAuctionTermsData(
            pricePerSqm: $rate,
            minimumPrice: $sellerMinimum ?? ($house->size * $rate),
            durationSeconds: $this->getDurationSeconds($sellerMinimum),
            minimumLevel: $this->getIntegerConfigValue('minimum_level', 1, 100000),
            premiumRequired: $premium,
            bidIncrement: $this->getIntegerConfigValue('bid_increment', 1, 2147483647),
            antiSnipingSeconds: $this->getIntegerConfigValue('anti_sniping_seconds', 0, 3600),
            extensionCapSeconds: $this->getIntegerConfigValue('maximum_extension_seconds', 0, 86400),
            maximumPerCharacter: $this->getIntegerConfigValue('maximum_per_character', 1, 100),
            maximumPerAccount: $this->getIntegerConfigValue('maximum_per_account', 1, 1000),
            guildSharedLimit: $this->getBooleanConfigValue('guild_houses_shared_limit'),
            maximumGuildChar: $this->getIntegerConfigValue('maximum_guild_per_character', 1, 100),
            maximumGuildAccount: $this->getIntegerConfigValue('maximum_guild_per_account', 1, 1000),
        );
    }

    /** @throws InvalidArgumentException If the selected market duration is outside the supported range. */
    private function getDurationSeconds(?int $sellerMinimum): int
    {
        $block = $sellerMinimum === null ? 'auctions' : 'sales';

        return $this->getIntegerConfigValue('duration_hours', 1, 8760, $block) * 3600;
    }

    /** @throws InvalidArgumentException If an auction setting is not a bounded canonical integer. */
    private function getIntegerConfigValue(string $key, int $minimum, int $maximum, string $block = 'auctions'): int
    {
        $raw = $this->config->get('game-houses.'.$block.'.'.$key);
        $value = (is_string($raw) || is_int($raw)) && preg_match('/^(0|[1-9][0-9]*)$/D', (string) $raw)
            ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]])
            : false;
        if (! is_int($value)) {
            throw new InvalidArgumentException('Invalid house auction setting: '.$key);
        }

        return $value;
    }

    /** @throws InvalidArgumentException If a boolean is misspelled or absent. */
    private function getBooleanConfigValue(string $key): bool
    {
        $raw = $this->config->get('game-houses.auctions.'.$key);
        $value = $raw === null || $raw === '' ? null : filter_var($raw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($value === null) {
            throw new InvalidArgumentException('Invalid house auction setting: '.$key);
        }

        return $value;
    }
}
