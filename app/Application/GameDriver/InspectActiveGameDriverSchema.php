<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Throwable;

final readonly class InspectActiveGameDriverSchema
{
    public function __construct(private ResolveActiveGameDriver $driverResolver) {}

    /** Inspect through the driver boundary so core never reads engine-specific schema metadata. */
    public function inspect(): GameSchemaValidationResultData
    {
        $driver = $this->driverResolver->resolve();

        if ($driver->descriptor()->key === 'null') {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverDisabled,
                'Game driver integration is disabled.',
            );
        }

        if (! $driver instanceof GameDriverSchemaInspectorInterface) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::CapabilityNotSupported,
                'The configured game driver does not provide schema inspection.',
            );
        }

        try {
            return $driver->inspectGameSchema();
        } catch (GameDriverOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::Unexpected,
                'Game schema inspection failed unexpectedly.',
                $exception,
            );
        }
    }
}
