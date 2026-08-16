<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class PublicCharacterConfiguration
{
    public function __construct(private Repository $config) {}

    public function minimumSearchLength(): int
    {
        return $this->integer('game-characters.search.minimum_length', 1, 64);
    }

    public function maximumSearchLength(): int
    {
        return $this->integer('game-characters.search.maximum_length', 2, 255);
    }

    public function resultsPerPage(): int
    {
        return $this->integer('game-characters.search.results_per_page', 1, 100);
    }

    public function guestRateLimit(): int
    {
        return $this->integer('game-characters.search.guest_rate_limit', 1, 10_000);
    }

    public function authenticatedRateLimit(): int
    {
        return $this->integer('game-characters.search.authenticated_rate_limit', 1, 10_000);
    }

    public function rateLimitDecaySeconds(): int
    {
        return $this->integer('game-characters.search.rate_limit_decay_seconds', 1, 3_600);
    }

    /** Validate relational bounds in addition to each scalar setting. */
    public function ensureIsValid(): void
    {
        if ($this->minimumSearchLength() > $this->maximumSearchLength()) {
            throw new InvalidArgumentException('The minimum character-search length cannot exceed the maximum.');
        }

        $this->resultsPerPage();
        $this->guestRateLimit();
        $this->authenticatedRateLimit();
        $this->rateLimitDecaySeconds();
    }

    private function integer(string $key, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get($key), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("Configuration [{$key}] must be between {$minimum} and {$maximum}.");
        }

        return $value;
    }
}
