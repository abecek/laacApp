<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeDiscardableConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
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

    /**
     * Only explicit source contracts permit safe resolution of an unchanged expired envelope.
     *
     * @throws GameBridgeException If the result consumer is missing or incompatible.
     * @throws BindingResolutionException If the consumer cannot be constructed.
     * @throws Throwable If a registered consumer factory or extension fails.
     */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        $consumer = $this->resolve($operation->operation);

        return $consumer instanceof GameBridgeExpiryConsumerInterface && $consumer->canDeliverExpired($operation);
    }

    /**
     * Discard an expired presentation independently of its source availability.
     *
     * @throws BindingResolutionException If the consumer cannot be constructed.
     * @throws QueryException If the local expiration cannot be persisted.
     * @throws Throwable If a registered consumer factory or extension fails.
     */
    public function discardExpired(GameBridgeOperation $operation): bool
    {
        $handler = $this->consumers[$operation->operation] ?? null;
        if ($handler === null || ! is_a($handler, GameBridgeDiscardableConsumerInterface::class, true)) {
            return false;
        }
        $this->container->make($handler)->discardExpired($operation);

        return true;
    }
}
