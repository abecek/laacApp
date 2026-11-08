<?php

declare(strict_types=1);

namespace App\Application\Media;

use App\Application\Media\Data\ImageUploadPolicy;
use finfo;
use GdImage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class RasterImageCodec
{
    /**
     * Bound bytes and pixel allocation before decoding; callers own the returned GD resource.
     *
     * @return array{GdImage, string, int, int}
     *
     * @throws ValidationException If bytes, format, dimensions or decoding violate the upload policy.
     */
    public function decode(UploadedFile $file, ImageUploadPolicy $policy): array
    {
        $path = $this->filePath($file, $policy);
        $details = $this->withoutWarnings(fn () => getimagesize($path));
        if (! is_array($details)) {
            $this->reject('The uploaded file is not a readable image.');
        }
        $mime = $details['mime'];
        $this->validateHeader($details, $policy);
        $contents = $this->contents($path, $mime, $policy);
        $image = $this->withoutWarnings(fn () => imagecreatefromstring($contents));
        if (! $image instanceof GdImage) {
            $this->reject('The uploaded image could not be decoded safely.');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return [$image, $mime, $details[0], $details[1]];
    }

    /**
     * Write pixels only: never persist the uploaded container, metadata or trailing payload.
     *
     * @throws ValidationException If the installed GD library cannot encode this format.
     */
    public function encode(GdImage $image, string $mimeType): string
    {
        ob_start();
        try {
            $encoded = match ($mimeType) {
                'image/jpeg' => imagejpeg($image, null, 90),
                'image/png' => imagepng($image, null, 6),
                'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 88),
                default => false,
            };
            $contents = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $encoded || ! is_string($contents)) {
            $this->reject('This image format is not supported by the configured PHP image library.');
        }

        return $contents;
    }

    /** @throws ValidationException If the upload is missing, incomplete or larger than the policy's byte limit. */
    private function filePath(UploadedFile $file, ImageUploadPolicy $policy): string
    {
        $path = $file->getRealPath();
        if (! $file->isValid() || ! is_string($path) || $file->getSize() < 1
            || $file->getSize() > $policy->maxBytes) {
            $this->reject('The image exceeds the allowed file size.');
        }

        return $path;
    }

    /**
     * Reject decoded pixel allocation before GD sees the full payload.
     *
     * @param  array{0: int, 1: int, mime: string}  $details
     *
     * @throws ValidationException If MIME or dimensions violate the policy.
     */
    private function validateHeader(array $details, ImageUploadPolicy $policy): void
    {
        if (! in_array($details['mime'], $policy->mimeTypes, true)
            || ! in_array($details['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $this->reject('Only JPEG, PNG, and WebP images are allowed.');
        }
        if ($details[0] < $policy->minWidth || $details[1] < $policy->minHeight
            || $details[0] > $policy->maxWidth || $details[1] > $policy->maxHeight
            || $policy->maxPixels < $details[0] * $details[1]) {
            $this->reject('The image dimensions do not match the allowed size.');
        }
    }

    /** @throws ValidationException If bytes changed, MIME is inconsistent, or the input is animated. */
    private function contents(string $path, string $mime, ImageUploadPolicy $policy): string
    {
        $contents = file_get_contents($path);
        if (! is_string($contents) || strlen($contents) > $policy->maxBytes
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== $mime) {
            $this->reject('The uploaded file is not a readable image.');
        }
        $animationMarker = match ($mime) {
            'image/webp' => 'ANIM', 'image/png' => 'acTL', default => null,
        };
        if ($policy->rejectAnimation && $animationMarker !== null && str_contains($contents, $animationMarker)) {
            $this->reject('Animated images are not allowed.');
        }

        return $contents;
    }

    /** Convert expected GD/header warnings from untrusted input into the caller's explicit validation errors. */
    private function withoutWarnings(callable $read): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $read();
        } finally {
            restore_error_handler();
        }
    }

    /** @throws ValidationException Always, with a public-safe upload-field message. */
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['upload' => __($message)]);
    }
}
