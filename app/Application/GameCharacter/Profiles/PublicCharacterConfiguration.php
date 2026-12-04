<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Keep validated public character settings together; public methods are configuration accessors and validation.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final readonly class PublicCharacterConfiguration
{
    public function __construct(private Repository $config) {}

    /** Explicit opt-out applies only to profile throttling, not to the search limiter. */
    public function profileRateLimitEnabled(): bool
    {
        $value = filter_var(
            $this->config->get('game-characters.profile.rate_limit_enabled'),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );

        if (! is_bool($value)) {
            throw new InvalidArgumentException('Character profile rate-limit enabled must be a boolean.');
        }

        return $value;
    }

    public function profileRateLimitPerMinute(): int
    {
        return $this->integer('game-characters.profile.rate_limit_per_minute', 1, 10_000);
    }

    /**
     * Control whether optional public sections display data or an unavailable state.
     *
     * @return array{outfit: bool, equipment: bool}
     *
     * @throws InvalidArgumentException If an optional section flag is invalid.
     */
    public function profileSections(): array
    {
        return ['outfit' => $this->profileSection('outfit'), 'equipment' => $this->profileSection('equipment')];
    }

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

    public function highscoreResultsPerPage(): int
    {
        return $this->integer('game-characters.highscores.default_results_per_page', 1, 100);
    }

    /** @return list<int> */
    public function highscoreResultsPerPageOptions(): array
    {
        $options = $this->config->get('game-characters.highscores.allowed_results_per_page', []);

        if (! is_array($options) || $options === []) {
            throw new InvalidArgumentException('At least one highscore page-size option must be configured.');
        }

        $validated = [];

        foreach ($options as $option) {
            $value = filter_var($option, FILTER_VALIDATE_INT);

            if (! is_int($value) || $value < 1 || $value > 100 || in_array($value, $validated, true)) {
                throw new InvalidArgumentException('Highscore page-size options must be unique integers up to 100.');
            }

            $validated[] = $value;
        }

        return $validated;
    }

    /** Validate relational bounds in addition to each scalar setting. */
    public function ensureIsValid(): void
    {
        $this->profileRateLimitEnabled();
        $this->profileRateLimitPerMinute();
        $this->profileSections();

        if ($this->minimumSearchLength() > $this->maximumSearchLength()) {
            throw new InvalidArgumentException('The minimum character-search length cannot exceed the maximum.');
        }

        $this->resultsPerPage();
        $this->guestRateLimit();
        $this->authenticatedRateLimit();
        $this->rateLimitDecaySeconds();

        if (! in_array($this->highscoreResultsPerPage(), $this->highscoreResultsPerPageOptions(), true)) {
            throw new InvalidArgumentException('The default highscore page size must be one of the allowed options.');
        }
    }

    /**
     * @throws InvalidArgumentException If the optional profile section flag is not boolean.
     */
    private function profileSection(string $section): bool
    {
        $enabled = filter_var(
            $this->config->get('game-characters.profile.show_'.$section, false),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );
        if ($enabled === null) {
            throw new InvalidArgumentException("Character profile section [{$section}] must be a boolean.");
        }

        return $enabled;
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
