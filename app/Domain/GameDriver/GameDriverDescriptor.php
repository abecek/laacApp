<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

final readonly class GameDriverDescriptor
{
    /**
     * Describe a registered driver without exposing its connection details or implementation classes.
     *
     * @param  list<GameDriverCapability>  $capabilities
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $packageName,
        public string $version,
        public int $apiVersion,
        public string $profile,
        public array $capabilities,
    ) {}

    public function supports(GameDriverCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }
}
