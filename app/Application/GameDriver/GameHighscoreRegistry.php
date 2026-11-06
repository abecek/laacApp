<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use InvalidArgumentException;

final class GameHighscoreRegistry
{
    /** @var array<string, list<HighscoreCategoryData>> */
    private array $categories = [];

    /**
     * Trusted package code registers supported categories without resolving a source connection.
     *
     * @param  array<array-key, mixed>  $categories
     */
    public function register(string $driver, string $profile, array $categories): void
    {
        $index = $driver.':'.$profile;
        if (isset($this->categories[$index])) {
            throw new InvalidArgumentException('Highscore categories are already registered for this profile.');
        }
        $keys = [];
        $validated = [];
        foreach ($categories as $category) {
            if (! $category instanceof HighscoreCategoryData
                || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $category->key) !== 1
                || trim($category->label) === '' || isset($keys[$category->key])) {
                throw new InvalidArgumentException('Highscore definitions must have unique safe keys and labels.');
            }
            $keys[$category->key] = true;
            $validated[] = $category;
        }
        $this->categories[$index] = $validated;
    }

    /**
     * Unsupported drivers retain the existing level ranking without inventing skill support.
     *
     * @return list<HighscoreCategoryData>
     */
    public function categories(string $driver, string $profile): array
    {
        return $this->categories[$driver.':'.$profile] ?? [new HighscoreCategoryData('level', 'Level')];
    }
}
