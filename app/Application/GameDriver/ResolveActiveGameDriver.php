<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverFailureCategory;
use InvalidArgumentException;
use Throwable;

final readonly class ResolveActiveGameDriver
{
    public function __construct(
        private GameDriverConfiguration $configuration,
        private GameDriverRegistry $registry,
        private NullGameDriver $nullDriver,
        private GameDriverContractValidator $contractValidator,
    ) {}

    /**
     * Resolve and validate a configured driver without instantiating arbitrary environment-provided classes.
     *
     * @throws GameDriverOperationException If configuration, registration, API compatibility or initialization fails.
     */
    public function resolve(): GameDriverInterface
    {
        try {
            $this->configuration->ensureIsValid();
        } catch (InvalidArgumentException $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ConfigurationInvalid,
                'The game driver configuration is invalid.',
                $exception,
            );
        }

        $key = $this->configuration->activeDriverKey();

        if ($key === 'null') {
            return $this->nullDriver;
        }

        try {
            $driver = $this->registry->resolve($key, $this->configuration->profile());

            if (! $driver instanceof GameDriverInterface) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverNotRegistered,
                    'The configured game driver is not installed or registered.',
                );
            }

            $descriptor = $driver->descriptor();

            if ($descriptor->key !== $key || $descriptor->apiVersion !== GameDriverApiVersion::CURRENT) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The configured game driver is incompatible with this LAAC version.',
                );
            }

            $this->contractValidator->validate($driver, $key);
        } catch (GameDriverOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::Unexpected,
                'The configured game driver could not be initialized.',
                $exception,
            );
        }

        return $driver;
    }
}
