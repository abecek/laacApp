<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\Content\MediaAssetPickerCatalog;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingMediaValue
{
    public function __construct(private MediaAssetPickerCatalog $media) {}

    /** Validate images chosen in System Settings or supplied by CSV. */
    public function normalize(string $uuid): ?string
    {
        if ($uuid === '') {
            return null;
        }
        if (! Str::isUuid($uuid) || $this->media->findAsset($uuid) === null) {
            throw new InvalidArgumentException('Choose an active image from the Media Library.');
        }

        return $uuid;
    }
}
