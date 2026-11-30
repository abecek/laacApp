<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/** @SuppressWarnings("PHPMD.TooManyPublicMethods") */
final readonly class ContentMediaConfiguration
{
    /** @var list<string> */
    private const array SAFE_IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private const int MIN_MAX_FILE_SIZE_BYTES = 1_024;

    private const int MAX_MAX_FILE_SIZE_BYTES = 10_485_760;

    private const int MIN_IMAGE_DIMENSION = 1;

    private const int MAX_IMAGE_DIMENSION = 20_000;

    private const int MIN_IMAGE_PIXELS = 1;

    private const int MAX_IMAGE_PIXELS = 100_000_000;

    private const int MIN_THUMBNAIL_SIZE = 64;

    private const int MAX_THUMBNAIL_SIZE = 2_000;

    private const int MIN_ORPHAN_GRACE_SECONDS = 3_600;

    private const int MAX_ORPHAN_GRACE_SECONDS = 2_592_000;

    private const int MIN_CLEANUP_BATCH_SIZE = 1;

    private const int MAX_CLEANUP_BATCH_SIZE = 1_000;

    public function __construct(
        private ConfigRepository $config,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->config->get('content.media.enabled', true);
    }

    public function disk(): string
    {
        return $this->normalizedString('content.media.disk', 'public');
    }

    public function directory(): string
    {
        $directory = trim($this->normalizedString('content.media.directory', 'content/media'), '/');

        return $directory !== '' && ! str_contains($directory, '..') ? $directory : 'content/media';
    }

    /** @return list<string> */
    public function acceptedMimeTypes(): array
    {
        $configuredTypes = $this->config->get('content.media.accepted_mime_types');

        if (! is_array($configuredTypes)) {
            return self::SAFE_IMAGE_MIME_TYPES;
        }

        $types = array_values(array_intersect(self::SAFE_IMAGE_MIME_TYPES, $configuredTypes));

        return $types !== [] ? $types : self::SAFE_IMAGE_MIME_TYPES;
    }

    public function maxFileSizeBytes(): int
    {
        return $this->normalizedInteger(
            'content.media.max_file_bytes',
            5_242_880,
            self::MIN_MAX_FILE_SIZE_BYTES,
            self::MAX_MAX_FILE_SIZE_BYTES,
        );
    }

    /** Filament's upload hints accept whole KiB. The server validates against the exact byte limit. */
    public function maxUploadSizeKilobytes(): int
    {
        return intdiv($this->maxFileSizeBytes() + 1_023, 1_024);
    }

    public function maxWidth(): int
    {
        return $this->normalizedInteger(
            'content.media.max_width',
            12_000,
            self::MIN_IMAGE_DIMENSION,
            self::MAX_IMAGE_DIMENSION,
        );
    }

    public function maxHeight(): int
    {
        return $this->normalizedInteger(
            'content.media.max_height',
            12_000,
            self::MIN_IMAGE_DIMENSION,
            self::MAX_IMAGE_DIMENSION,
        );
    }

    public function maxPixels(): int
    {
        return $this->normalizedInteger(
            'content.media.max_pixels',
            40_000_000,
            self::MIN_IMAGE_PIXELS,
            self::MAX_IMAGE_PIXELS,
        );
    }

    public function thumbnailMaxSize(): int
    {
        return $this->normalizedInteger(
            'content.media.thumbnail_max_size',
            480,
            self::MIN_THUMBNAIL_SIZE,
            self::MAX_THUMBNAIL_SIZE,
        );
    }

    public function orphanCleanupEnabled(): bool
    {
        return (bool) $this->config->get('content.media.orphan_cleanup.enabled', false);
    }

    public function orphanCleanupSchedule(): string
    {
        return $this->normalizedString('content.media.orphan_cleanup.schedule', '30 3 * * *');
    }

    public function orphanGraceSeconds(): int
    {
        return $this->normalizedInteger(
            'content.media.orphan_cleanup.grace_seconds',
            86_400,
            self::MIN_ORPHAN_GRACE_SECONDS,
            self::MAX_ORPHAN_GRACE_SECONDS,
        );
    }

    public function orphanCleanupBatchSize(): int
    {
        return $this->normalizedInteger(
            'content.media.orphan_cleanup.batch_size',
            100,
            self::MIN_CLEANUP_BATCH_SIZE,
            self::MAX_CLEANUP_BATCH_SIZE,
        );
    }

    public function managesPath(string $path): bool
    {
        $prefix = $this->directory().'/';

        return str_starts_with($path, $prefix)
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            && ! str_contains($path, '//')
            && basename($path) !== '';
    }

    private function normalizedString(string $configKey, string $defaultValue): string
    {
        $value = $this->config->get($configKey);

        if (! is_string($value) || trim($value) === '') {
            return $defaultValue;
        }

        return trim($value);
    }

    private function normalizedInteger(string $configKey, int $default, int $minimum, int $maximum): int
    {
        $value = $this->config->get($configKey);

        if (! is_numeric($value)) {
            return $default;
        }

        return min(max((int) $value, $minimum), $maximum);
    }
}
