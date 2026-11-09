<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameDriver\GameDriverConfiguration;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class GuildConfiguration
{
    public function __construct(
        private Repository $configuration,
        private GameDriverConfiguration $driver,
    ) {}

    /** @return array{server_key: string, driver_key: string, driver_profile: string} */
    public function scope(): array
    {
        return ['server_key' => $this->driver->serverKey(), 'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile()];
    }

    public function enabled(string $feature = 'enabled'): bool
    {
        return filter_var($this->configuration->get('game-guilds.'.$feature, false), FILTER_VALIDATE_BOOL);
    }

    /** @throws InvalidArgumentException If an operator setting is malformed or exceeds its declared bound. */
    public function number(string $key, int $minimum = 1, int $maximum = 100000): int
    {
        $value = filter_var($this->configuration->get('game-guilds.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);
        if (! is_int($value)) {
            throw new InvalidArgumentException('Invalid guild configuration: '.$key);
        }

        return $value;
    }
}
