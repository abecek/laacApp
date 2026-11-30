<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Support\FileSize;
use InvalidArgumentException;

final class DownloadConfiguration
{
    public const int CHUNK_BYTES = 4_194_304;

    /**
     * Convert a whole number of bytes or a size with a decimal or binary unit to bytes.
     *
     * @throws InvalidArgumentException When the limit is invalid or too large to represent.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function getMaxFileBytes(): int
    {
        try {
            return FileSize::parse(config('downloads.max_file_bytes'));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                'MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_MAX_PACKAGE_SIZE: '.$exception->getMessage(),
                previous: $exception,
            );
        }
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
