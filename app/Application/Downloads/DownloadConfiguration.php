<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use InvalidArgumentException;

final class DownloadConfiguration
{
    public const int CHUNK_BYTES = 4_194_304;

    private const array BYTES_PER_UNIT = [
        'B' => 1,
        'KB' => 1_000,
        'MB' => 1_000_000,
        'GB' => 1_000_000_000,
        'TB' => 1_000_000_000_000,
        'KIB' => 1_024,
        'MIB' => 1_048_576,
        'GIB' => 1_073_741_824,
        'TIB' => 1_099_511_627_776,
    ];

    /**
     * Convert a whole number of bytes or a size with a decimal or binary unit to bytes.
     *
     * @throws InvalidArgumentException When the limit is invalid or too large to represent.
     */
    public function getMaxFileBytes(): int
    {
        $configured = config('downloads.max_file_bytes');
        $message = 'DOWNLOADS_MAX_FILE_BYTES must be a positive whole size, such as 100MB or 1GiB.';
        if ((! is_int($configured) && ! is_string($configured))
            || preg_match('/^([+]?[1-9][0-9]*)[ \t]*(B|[KMGT]I?B)?$/iD', trim((string) $configured), $size) !== 1) {
            throw new InvalidArgumentException($message);
        }

        $multiplier = self::BYTES_PER_UNIT[strtoupper($size[2] ?? 'B')];
        $limit = filter_var($size[1], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, $multiplier)],
        ]);
        if ($limit === false) {
            throw new InvalidArgumentException($message);
        }

        return $limit * $multiplier;
    }

    public function isKeepingOlderReleases(): bool
    {
        return $this->getBooleanConfigValue('keep_older_releases');
    }

    public function isNginxAccelerationEnabled(): bool
    {
        return $this->getBooleanConfigValue('nginx_acceleration');
    }

    public function isApiAuthenticationEnabled(): bool
    {
        return $this->getBooleanConfigValue('api_auth');
    }

    /** @throws InvalidArgumentException When an operator configures an invalid boolean. */
    private function getBooleanConfigValue(string $key): bool
    {
        $value = filter_var(config("downloads.{$key}"), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($value === null) {
            throw new InvalidArgumentException("Invalid downloads configuration: {$key}.");
        }

        return $value;
    }
}
