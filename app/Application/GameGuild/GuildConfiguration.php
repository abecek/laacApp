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
        if (in_array($feature, ['creation_enabled', 'management_enabled', 'lifecycle_enabled'], true)
            && ! $this->allowsNewWrites()) {
            return false;
        }

        return filter_var($this->configuration->get('game-guilds.'.$feature, false), FILTER_VALIDATE_BOOL);
    }

    public function allowsNewWrites(): bool
    {
        return $this->configuration->get('game-guilds.mode') === 'read_write';
    }

    /** War diplomacy keeps its own access mode and the established management policy. */
    public function isWarDiplomacyEnabled(): bool
    {
        return $this->enabled('wars_enabled')
            && filter_var($this->configuration->get('game-guilds.management_enabled', false), FILTER_VALIDATE_BOOL);
    }

    public function allowsNewWars(): bool
    {
        return $this->configuration->get('game-guilds.wars_mode') === 'read_write';
    }

    public function usesRuntime(): bool
    {
        return $this->configuration->get('game-guilds.write_backend') === 'bridge';
    }

    /** Select one explicit protocol; missing v2 capabilities never silently downgrade an online operation. */
    public function bridgeOperation(string $legacyOperation): string
    {
        return $this->usesRuntime() && str_ends_with($legacyOperation, '.v1')
            ? substr($legacyOperation, 0, -3).'.v2' : $legacyOperation;
    }

    /** @throws InvalidArgumentException If the summary limit exceeds its VARCHAR storage capacity. */
    public function shortDescriptionMaximumLength(): int
    {
        return $this->number('short_description_maximum_length', 1, 255);
    }

    /** @throws InvalidArgumentException If the limit cannot safely fit four-byte UTF-8 characters in TEXT. */
    public function descriptionMaximumLength(): int
    {
        return $this->number('description_maximum_length', 1, 16000);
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
