<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameHouse\HouseConfiguration;
use App\Support\Duration;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class HouseRentConfiguration
{
    public function __construct(
        private Repository $config,
        private HouseConfiguration $houses,
    ) {}

    public function isEnabled(): bool
    {
        return $this->houses->getMode() === 'read_write' && $this->isConfigured();
    }

    public function isConfigured(): bool
    {
        return $this->config->get('game-houses.rent.enabled') === true;
    }

    public function isMailEnabled(): bool
    {
        return $this->config->get('game-houses.rent.mail_enabled') === true;
    }

    public function isOwnershipPremiumRequired(): bool
    {
        return $this->config->get('game-houses.rent.premium_required') === true;
    }

    /** Resolve positive durations with a minimum of one scheduler tick. */
    public function getSeconds(string $key): int
    {
        return self::durationSeconds($this->config->get('game-houses.rent.'.$key));
    }

    /** @throws InvalidArgumentException If the duration is outside the house billing range. */
    public static function durationSeconds(mixed $value): int
    {
        return Duration::inUnit($value, 's', 60, 315_360_000, requireUnit: true);
    }

    /** @throws InvalidArgumentException If the duration is outside the house billing range. */
    public static function normalizeDuration(mixed $value): string
    {
        self::durationSeconds($value);

        return str_replace([' ', "\t"], '', strtolower(trim((string) $value)));
    }

    /** @return array<string, int> */
    public function getTerms(): array
    {
        $attempts = $this->houses->getIntegerConfigValue('rent.maximum_attempts', 100);
        $warnings = filter_var($this->config->get('game-houses.rent.maximum_warnings'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if ($warnings === false) {
            throw new InvalidArgumentException('Invalid house rent warning limit.');
        }

        return ['interval_seconds' => $this->getSeconds('interval'), 'retry_seconds' => $this->getSeconds('retry'),
            'grace_seconds' => $this->getSeconds('grace'), 'maximum_attempts' => $attempts,
            'maximum_warnings' => $warnings];
    }
}
