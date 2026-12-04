<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Highscores;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameHighscoreRegistry;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class PublicHighscoreConfiguration
{
    public function __construct(
        private Repository $config,
        private GameDriverConfiguration $driver,
        private GameHighscoreRegistry $registry,
    ) {}

    /** One public ceiling applies after eligibility and vocation filters, not to synchronization. */
    public function maximumResults(): int
    {
        $value = filter_var($this->config->get('game-highscores.maximum_results', 200), FILTER_VALIDATE_INT);
        if (! is_int($value) || $value < 1 || $value > 100_000) {
            throw new InvalidArgumentException('Highscore maximum results must be between 1 and 100000.');
        }

        return $value;
    }

    /** @return list<HighscoreCategoryData> */
    public function categories(): array
    {
        $supported = [];
        foreach ($this->registry->categories($this->driver->activeDriverKey(), $this->driver->profile()) as $category) {
            $supported[$category->key] = $category;
        }
        $keys = $this->settings()['categories'] ?? array_keys($supported);
        if (! is_array($keys) || ! array_is_list($keys) || $keys === []
            || count(array_unique($keys, SORT_REGULAR)) !== count($keys)) {
            throw new InvalidArgumentException('Enabled highscore categories must be a non-empty unique list.');
        }
        $enabled = [];
        foreach ($keys as $key) {
            if (! is_string($key) || ! isset($supported[$key])) {
                throw new InvalidArgumentException(
                    'An enabled highscore category is not supported by the active profile.',
                );
            }
            $enabled[] = $supported[$key];
        }

        return $enabled;
    }

    public function defaultCategory(): string
    {
        $categories = $this->categories();
        $key = $this->settings()['default_category'] ?? $categories[0]->key;
        if (! is_string($key) || ! in_array($key, array_column($categories, 'key'), true)) {
            throw new InvalidArgumentException('The default highscore category must be enabled.');
        }

        return $key;
    }

    /** Fail closed for untrusted category input before constructing a ranking query. */
    public function requireCategory(string $key): HighscoreCategoryData
    {
        foreach ($this->categories() as $category) {
            if ($category->key === $key) {
                return $category;
            }
        }
        throw new InvalidArgumentException('Unknown or disabled highscore category.');
    }

    /** Profile identifiers contain dots and must be indexed literally. */
    private function settings(): array
    {
        $profiles = $this->config->get('game-highscores.profiles', []);
        $settings = is_array($profiles)
            ? ($profiles[$this->driver->activeDriverKey()][$this->driver->profile()] ?? []) : null;
        if (! is_array($settings)) {
            throw new InvalidArgumentException('Highscore profile settings must be an array.');
        }

        return $settings;
    }
}
