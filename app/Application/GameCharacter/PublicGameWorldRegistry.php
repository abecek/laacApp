<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicGameWorldData;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class PublicGameWorldRegistry
{
    public function __construct(private Repository $config) {}

    /** Return the default public world and fail closed on invalid deployment configuration. */
    public function default(): PublicGameWorldData
    {
        return $this->requirePublic($this->configurationString('game-worlds.default'));
    }

    /** Resolve a world that operators explicitly allowed for public reads. */
    public function requirePublic(string $worldKey): PublicGameWorldData
    {
        $worlds = $this->configuredWorlds();
        $definition = $worlds[$worldKey] ?? null;

        if (! is_array($definition) || ! $this->boolean($definition['public'] ?? false)) {
            throw new InvalidArgumentException('The requested game world is not publicly available.');
        }

        return $this->world($worldKey, $definition);
    }

    /** @return list<PublicGameWorldData> */
    public function publicWorlds(): array
    {
        $publicWorlds = [];

        foreach ($this->configuredWorlds() as $worldKey => $definition) {
            if (is_string($worldKey) && is_array($definition) && $this->boolean($definition['public'] ?? false)) {
                $publicWorlds[] = $this->world($worldKey, $definition);
            }
        }

        return $publicWorlds;
    }

    /** Validate every configured world instead of waiting for a visitor to select a broken one. */
    public function ensureIsValid(): void
    {
        $worlds = $this->configuredWorlds();

        if ($worlds === []) {
            throw new InvalidArgumentException('At least one game world must be configured.');
        }

        foreach ($worlds as $worldKey => $definition) {
            if (! is_string($worldKey) || ! is_array($definition)) {
                throw new InvalidArgumentException('Every game world must have a safe string key and definition.');
            }

            $this->world($worldKey, $definition);
        }

        $this->default();
    }

    /** @return array<string, mixed> */
    private function configuredWorlds(): array
    {
        $worlds = $this->config->get('game-worlds.worlds', []);

        if (! is_array($worlds)) {
            throw new InvalidArgumentException('Game world configuration must be an array.');
        }

        return $worlds;
    }

    /** @param array<string, mixed> $definition */
    private function world(string $worldKey, array $definition): PublicGameWorldData
    {
        $this->identifier($worldKey, 'game world key');
        $name = $this->definitionString($definition, 'name');
        $serverKey = $this->definitionString($definition, 'server_key');
        $this->identifier($serverKey, 'game world server key');

        return new PublicGameWorldData($worldKey, $name, $serverKey);
    }

    /** @param array<string, mixed> $definition */
    private function definitionString(array $definition, string $key): string
    {
        $value = $definition[$key] ?? null;
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ($value === '') {
            throw new InvalidArgumentException("Game world [{$key}] must be a non-empty string.");
        }

        return $value;
    }

    private function configurationString(string $key): string
    {
        $value = $this->config->get($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function boolean(mixed $value): bool
    {
        $boolean = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        if (! is_bool($boolean)) {
            throw new InvalidArgumentException('Game world [public] must be a boolean value.');
        }

        return $boolean;
    }

    private function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $value) !== 1) {
            throw new InvalidArgumentException("The {$label} must be a safe lowercase identifier.");
        }
    }
}
