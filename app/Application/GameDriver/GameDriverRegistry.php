<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Domain\GameDriver\Contracts\GameDriverInterface;
use Closure;
use InvalidArgumentException;

final class GameDriverRegistry
{
    /** @var array<string, Closure(string): GameDriverInterface> */
    private array $factories = [];

    /** @var array<string, Closure(): list<string>> */
    private array $profiles = [];

    /**
     * Register a lazily-created driver and reject packages competing for the same public key.
     *
     * @param  Closure(string): GameDriverInterface  $factory
     * @param  (Closure(): list<string>)|null  $profiles
     */
    public function register(string $key, Closure $factory, ?Closure $profiles = null): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $key) !== 1) {
            throw new InvalidArgumentException('A game driver key must be a safe lowercase identifier.');
        }

        if (isset($this->factories[$key])) {
            throw new InvalidArgumentException("Game driver [{$key}] is already registered.");
        }

        $this->factories[$key] = $factory;
        if ($profiles !== null) {
            $this->profiles[$key] = $profiles;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->factories[$key]);
    }

    public function resolve(string $key, string $profile): ?GameDriverInterface
    {
        $factory = $this->factories[$key] ?? null;

        return $factory instanceof Closure ? $factory($profile) : null;
    }

    /** @return list<string>|null Null means the driver accepts profiles without publishing a list. */
    public function registeredProfiles(string $key): ?array
    {
        return isset($this->profiles[$key]) ? ($this->profiles[$key])() : null;
    }

    /** @return list<string> */
    public function registeredKeys(): array
    {
        $keys = array_keys($this->factories);
        sort($keys);

        return $keys;
    }
}
