<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Support\Duration;
use Illuminate\Support\Env;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class DurationEnvironment
{
    /** Deployment-only units and ranges that differ from non-negative seconds. */
    private const array DEPLOYMENT_UNITS = [
        'ADMIN_ACTIVATION_TOKEN_TTL_TIME' => ['h', 0, 2_147_483_647],
        'GAME_ACCOUNT_OPERATIONS_LOG_RETENTION_TIME' => ['d', 0, 2_147_483_647],
        'GAME_DB_CONNECT_TIMEOUT_TIME' => ['s', 1, 2_147_483_647],
        'GAME_DB_DIAGNOSTIC_DECAY_TIME' => ['s', 1, 300],
        'GAME_DB_SSH_CONNECT_TIMEOUT_TIME' => ['s', 1, 60],
        'GAME_DB_SSH_SERVER_ALIVE_INTERVAL_TIME' => ['s', 1, 300],
        'LOG_DAILY_TIME' => ['d', 0, 2_147_483_647],
        'PUBLIC_LOCALE_COOKIE_TIME' => ['d', 0, 1_000_000],
        'SECURITY_OPERATIONS_LOG_RETENTION_TIME' => ['d', 0, 2_147_483_647],
        'SESSION_LIFETIME_TIME' => ['m', 0, 2_147_483_647],
    ];

    public static function isConfigured(string $key, ?string $fallback = null): bool
    {
        return self::deploymentKey($key, $fallback) !== null;
    }

    /**
     * Validate explicit deployment values during Laravel configuration loading.
     *
     * @throws InvalidArgumentException If the value is invalid for the consumer's unit or limits.
     */
    public static function read(string $key, int|string $default, ?string $fallback = null): int|string
    {
        $source = self::deploymentKey($key, $fallback);
        if ($source === null) {
            return $default;
        }

        $definition = SettingsDefinitions::all()[$key] ?? null;
        $value = Env::getRepository()->get($source);

        try {
            if ($definition?->type === 'rent_duration') {
                return HouseRentConfiguration::normalizeDuration($value);
            }

            [$unit, $minimum, $maximum] = self::DEPLOYMENT_UNITS[$key] ?? ['s', 0, 2_147_483_647];
            $unit = $definition->unit ?? $unit;
            $minimum = $definition->minimum ?? $minimum;
            $maximum = $definition->maximum ?? $maximum;

            return $definition?->type === 'duration_list'
                ? SettingDuration::listInUnit($value, $unit, $minimum, $maximum, requireUnit: true)
                : Duration::inUnit($value, $unit, $minimum, $maximum, requireUnit: true);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($source.': '.$exception->getMessage(), previous: $exception);
        }
    }

    private static function deploymentKey(string $key, ?string $fallback): ?string
    {
        $environment = Env::getRepository();
        if ($environment->get($key) !== null) {
            return $key;
        }

        return $fallback !== null && $environment->get($fallback) !== null ? $fallback : null;
    }
}
