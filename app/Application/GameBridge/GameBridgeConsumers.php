<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Throwable;

final class GameBridgeConsumers
{
    /** @var array<string, class-string<GameBridgeResultConsumerInterface>> */
    private array $consumers = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<GameBridgeResultConsumerInterface>  $consumer
     *
     * @throws LogicException If providers register two handlers for the same versioned operation.
     */
    public function register(string $operation, string $consumer): void
    {
        if (isset($this->consumers[$operation])) {
            throw new LogicException('Duplicate bridge result consumer: '.$operation);
        }
        $this->consumers[$operation] = $consumer;
    }

    /**
     * @throws GameBridgeException If the installed application has no handler for this operation version.
     * @throws BindingResolutionException If a registered result handler's dependencies cannot be resolved.
     * @throws Throwable If a registered extension's factory/constructor fails during container resolution.
     */
    public function resolve(string $operation): GameBridgeResultConsumerInterface
    {
        if (! isset($this->consumers[$operation])) {
            throw new GameBridgeException('No compatible application result handler is installed.');
        }

        return $this->container->make($this->consumers[$operation]);
    }
}
