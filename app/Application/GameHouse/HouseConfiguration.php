<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameDriver\GameDriverConfiguration;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class HouseConfiguration
{
    public function __construct(
        private Repository $config,
        private GameDriverConfiguration $driver,
    ) {}

    /** @return array{server_key: string, driver_key: string, driver_profile: string} */
    public function getScope(): array
    {
        return [
            'server_key' => $this->driver->serverKey(),
            'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile(),
        ];
    }

    public function isEnabled(): bool
    {
        return filter_var($this->config->get('game-houses.enabled'), FILTER_VALIDATE_BOOL);
    }

    public function isOutbidMailEnabled(): bool
    {
        return filter_var($this->config->get('game-houses.outbid_mail_enabled', true), FILTER_VALIDATE_BOOL);
    }

    /** Control recording and delivery of administrator emails for guild house sale approval. */
    public function isGuildSaleApprovalMailEnabled(): bool
    {
        return filter_var(
            $this->config->get('game-houses.sales.guild_approval_mail_enabled', true),
            FILTER_VALIDATE_BOOL,
        );
    }

    /**
     * Mirror the native signed-int32 price setting without inventing a price for unconfigured installations.
     *
     * @throws InvalidArgumentException If the configured native price is not -1 or a nonnegative integer.
     */
    public function getNativePricePerSqm(): ?int
    {
        $raw = $this->config->get('game-houses.native_price_per_sqm');
        if ($raw === null || $raw === '') {
            return null;
        }
        if ((! is_int($raw) && ! is_string($raw)) || ! preg_match('/^(?:-1|0|[1-9][0-9]*)$/D', (string) $raw)) {
            throw new InvalidArgumentException('Invalid Houses setting: native_price_per_sqm');
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => -1, 'max_range' => 2147483647]]);
        if (! is_int($value)) {
            throw new InvalidArgumentException('Invalid Houses setting: native_price_per_sqm');
        }

        return $value === -1 ? null : $value;
    }

    /** @throws InvalidArgumentException If a typo would otherwise silently change write ownership. */
    public function getMode(): string
    {
        $mode = $this->config->get('game-houses.mode');
        if (! in_array($mode, ['read', 'read_write'], true)) {
            throw new InvalidArgumentException('Houses mode must be read or read_write.');
        }

        return $mode;
    }

    /** @throws InvalidArgumentException If a configured safety or page bound is not a valid integer. */
    public function getIntegerConfigValue(string $key, int $maximum = 100000): int
    {
        $value = filter_var($this->config->get('game-houses.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $maximum]]);
        if (! is_int($value)) {
            throw new InvalidArgumentException('Invalid Houses setting: '.$key);
        }

        return $value;
    }

    /** Return a bounded operator label, never HTML or an inferred map name. */
    public function getTownName(string $townId): ?string
    {
        $name = $this->config->get('game-houses.town_names.'.$townId);

        return is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 255) : null;
    }

    /** @return array<int|string, string> Configured fallback labels accepted by the town display. */
    public function getTownNames(): array
    {
        $names = [];
        foreach (array_keys((array) $this->config->get('game-houses.town_names', [])) as $townId) {
            $name = $this->getTownName((string) $townId);
            if ($name !== null) {
                $names[$townId] = $name;
            }
        }

        return $names;
    }
}
