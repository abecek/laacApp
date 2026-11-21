<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use JsonException;
use stdClass;

final readonly class ReadHouseAuctionPricing
{
    public function __construct(
        private Repository $config,
        private Filesystem $files,
    ) {}

    /**
     * Validate the whole operator price list, including currently unused towns, before freezing any price.
     *
     * @throws InvalidArgumentException If the file, schema, town ID or exact integer price is invalid.
     */
    public function getRate(string $townId): int
    {
        $pricing = $this->getRates();

        return $pricing['towns'][$townId] ?? $pricing['default'];
    }

    /**
     * @return array{default: int, towns: array<int|string, int>}
     *
     * @throws InvalidArgumentException If the file or any pricing entry is invalid.
     */
    public function getRates(): array
    {
        $path = $this->config->get('game-houses.auctions.pricing_path');
        if (! is_string($path) || $path === '') {
            throw new InvalidArgumentException('The house auction pricing path is missing.');
        }
        $path = str_starts_with($path, '/') ? $path : base_path($path);
        if (! $this->files->isFile($path) || $this->files->size($path) > 65536) {
            throw new InvalidArgumentException('The house auction pricing file is missing or too large.');
        }
        try {
            $pricing = $this->decode($this->files->get($path));
        } catch (JsonException|FileNotFoundException $exception) {
            throw new InvalidArgumentException('The house auction pricing JSON cannot be read.', 0, $exception);
        }
        $default = $this->validateAmount($pricing->price_per_sqm);
        $rates = [];
        foreach (get_object_vars($pricing->towns) as $id => $rate) {
            if (! preg_match('/^(0|[1-9][0-9]{0,19})$/D', (string) $id)) {
                throw new InvalidArgumentException('Invalid town ID in the house pricing JSON.');
            }
            $rates[$id] = $this->validateAmount($rate);
        }

        return ['default' => $default, 'towns' => $rates];
    }

    /**
     * Preserve JSON object/list and number/string distinctions instead of silently coercing operator mistakes.
     *
     * @throws JsonException If the JSON syntax or nesting is invalid.
     * @throws InvalidArgumentException If the JSON does not match the supported schema.
     */
    private function decode(string $content): stdClass
    {
        $pricing = json_decode($content, false, 16, JSON_THROW_ON_ERROR);
        if (! $pricing instanceof stdClass || ! isset($pricing->price_per_sqm, $pricing->towns)
            || ! $pricing->towns instanceof stdClass
            || array_diff(array_keys(get_object_vars($pricing)), ['price_per_sqm', 'towns']) !== []) {
            throw new InvalidArgumentException('House pricing requires price_per_sqm and a towns object only.');
        }

        return $pricing;
    }

    /** @throws InvalidArgumentException If a price uses floats, numeric strings, negatives or exceeds int32. */
    private function validateAmount(mixed $value): int
    {
        if (! is_int($value) || $value < 0 || $value > 2147483647) {
            throw new InvalidArgumentException('House sqm prices must be JSON integers between 0 and 2147483647.');
        }

        return $value;
    }
}
