<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Application\Media\Data\ImageUploadPolicy;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class CharacterImageConfiguration
{
    public function __construct(private Repository $config) {}

    public function enabled(): bool
    {
        return filter_var($this->config->get('character-images.enabled'), FILTER_VALIDATE_BOOL);
    }

    /** @throws InvalidArgumentException If configured dimensions, formats or byte limits are unsafe. */
    public function policy(string $kind): ImageUploadPolicy
    {
        $this->validateKind($kind);
        $formats = array_map('trim', explode(',', (string) $this->config->get('character-images.allowed_formats')));
        $supported = ['png' => 'image/png', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
        if (array_diff($formats, array_keys($supported)) !== []) {
            throw new InvalidArgumentException('Character image formats must be a non-empty PNG/JPEG/WebP list.');
        }
        $avatarSize = $this->number('avatar_size', 1024);
        $width = $kind === 'avatar' ? $avatarSize : $this->number('background_width', 4096);
        $height = $kind === 'avatar' ? $avatarSize : $this->number('background_height', 4096);

        return new ImageUploadPolicy($this->number($kind.'_max_bytes', 10_485_760), $width, $height,
            $width * $height, array_values(array_intersect_key($supported, array_flip($formats))),
            $kind === 'avatar' ? $avatarSize : 1, $kind === 'avatar' ? $avatarSize : 1);
    }

    /** @throws InvalidArgumentException If the requested image slot is not supported. */
    public function validateKind(string $kind): void
    {
        if (! in_array($kind, ['avatar', 'background'], true)) {
            throw new InvalidArgumentException('Unknown character image kind.');
        }
    }

    /** @throws InvalidArgumentException If the mutation rate is outside safe bounds. */
    public function attempts(): int
    {
        return $this->number('requests_per_minute', 120);
    }

    /** @throws InvalidArgumentException If a numeric operator setting is malformed. */
    private function number(string $key, int $maximum): int
    {
        $number = filter_var($this->config->get('character-images.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $maximum]]);
        if (! is_int($number)) {
            throw new InvalidArgumentException('Invalid character image setting: '.$key);
        }

        return $number;
    }
}
