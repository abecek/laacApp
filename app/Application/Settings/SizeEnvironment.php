<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Support\FileSize;
use Illuminate\Support\Env;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SizeEnvironment
{
    /** @throws InvalidArgumentException If an explicit environment size is invalid or outside the permitted range. */
    public static function read(string $key, ?int $fallback = null): int
    {
        $definition = SettingsDefinitions::all()[$key];
        $envKey = $definition->envKey();
        $value = Env::getRepository()->get($envKey) ?? $fallback ?? $definition->default;

        try {
            return FileSize::parse($value, $definition->minimum ?? 1, $definition->maximum ?? PHP_INT_MAX);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($envKey.': '.$exception->getMessage(), previous: $exception);
        }
    }
}
