<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameDriver\GameHighscoreRegistry;
use Closure;
use InvalidArgumentException;

final class TfsProfileRegistry
{
    /** @var array<string, Closure(): TfsGameDriver> */
    private array $factories = [];

    public function __construct(private readonly GameHighscoreRegistry $highscores) {}

    /**
     * Register from trusted service-provider code, never from an environment-provided class name.
     *
     * @param  Closure(): TfsGameDriver  $factory
     * @param  list<HighscoreCategoryData>  $categories
     */
    public function register(string $profile, Closure $factory, array $categories): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $profile) !== 1 || isset($this->factories[$profile])) {
            throw new InvalidArgumentException('TFS profile keys must be safe and registered only once.');
        }
        $this->highscores->register('tfs', $profile, $categories);
        $this->factories[$profile] = $factory;
    }

    /**
     * @return list<string>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function availableKeys(): array
    {
        return array_values(array_unique([
            ...array_column(TfsAccountSchemaProfile::cases(), 'value'),
            ...array_keys($this->factories),
        ]));
    }

    public function resolve(string $profile): ?TfsGameDriver
    {
        $factory = $this->factories[$profile] ?? null;

        $driver = $factory instanceof Closure ? $factory() : null;
        if ($driver !== null && $driver->descriptor()->profile !== $profile) {
            throw new InvalidArgumentException('A registered TFS factory must return the requested profile.');
        }

        return $driver;
    }
}
