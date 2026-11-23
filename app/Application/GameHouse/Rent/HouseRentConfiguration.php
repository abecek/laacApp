<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameHouse\HouseConfiguration;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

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
        $value = $this->config->get('game-houses.rent.'.$key);
        if (! is_string($value) || ! preg_match('/^([1-9][0-9]{0,5})([mhd])$/D', $value, $matches)) {
            throw new InvalidArgumentException('Invalid house duration: '.$key);
        }

        $seconds = (int) $matches[1] * match ($matches[2]) {
            'm' => 60,
            'h' => 3600,
            'd' => 86400,
        };
        if ($seconds > 315360000) {
            throw new InvalidArgumentException('House duration exceeds ten years: '.$key);
        }

        return $seconds;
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
