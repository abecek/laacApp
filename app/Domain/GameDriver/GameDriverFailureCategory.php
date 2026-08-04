<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameDriverFailureCategory: string
{
    case DriverDisabled = 'driver_disabled';
    case DriverNotRegistered = 'driver_not_registered';
    case DriverApiIncompatible = 'driver_api_incompatible';
    case ConfigurationInvalid = 'configuration_invalid';
    case CapabilityNotSupported = 'capability_not_supported';
    case CheckpointIncompatible = 'checkpoint_incompatible';
    case LockUnavailable = 'lock_unavailable';
    case SourceUnavailable = 'source_unavailable';
    case ProjectionFailed = 'projection_failed';
    case Unexpected = 'unexpected';
}
