<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\ProcessedMediaImageData;
use GdImage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class MediaImageProcessor
{
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private ContentMediaConfiguration $configuration,
    ) {}

    /**
     * Decode and re-encode an uploaded image, stripping metadata and producing a bounded thumbnail.
     */
    public function process(UploadedFile $file): ProcessedMediaImageData
    {
        [$contents, $mimeType, $width, $height] = $this->readImage($file);
        $this->validateImage($mimeType, $width, $height);
        $image = $this->decodeImage($contents);

        try {
            $originalContents = $this->encode($image, $mimeType);
            [$thumbnail, $thumbnailWidth, $thumbnailHeight] = $this->thumbnail($image, $width, $height);

            try {
                $thumbnailContents = $this->encode($thumbnail, $mimeType);
            } finally {
                imagedestroy($thumbnail);
            }
        } finally {
            imagedestroy($image);
        }

        return new ProcessedMediaImageData(
            originalContents: $originalContents,
            thumbnailContents: $thumbnailContents,
            mimeType: $mimeType,
            extension: self::EXTENSIONS[$mimeType],
            width: $width,
            height: $height,
            thumbnailWidth: $thumbnailWidth,
            thumbnailHeight: $thumbnailHeight,
        );
    }

    /** @return array{string,string,int,int} */
    private function readImage(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $contents = is_string($path) ? file_get_contents($path) : false;
        $details = is_string($path) ? getimagesize($path) : false;

        if (! is_string($contents) || ! is_array($details)) {
            throw ValidationException::withMessages(['upload' => 'The uploaded file is not a readable image.']);
        }

        return [$contents, $details['mime'], $details[0], $details[1]];
    }

    private function validateImage(string $mimeType, int $width, int $height): void
    {
        if (! in_array($mimeType, $this->configuration->acceptedMimeTypes(), true)
            || ! isset(self::EXTENSIONS[$mimeType])) {
            throw ValidationException::withMessages(['upload' => 'Only JPEG, PNG, and WebP images are allowed.']);
        }

        if ($width < 1 || $height < 1
            || $width > $this->configuration->maxWidth()
            || $height > $this->configuration->maxHeight()
            || ($width * $height) > $this->configuration->maxPixels()) {
            throw ValidationException::withMessages(['upload' => 'The image dimensions exceed the configured limits.']);
        }
    }

    private function decodeImage(string $contents): GdImage
    {
        $image = imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['upload' => 'The uploaded image could not be decoded safely.']);
        }

        return $image;
    }

    /** @return array{GdImage,int,int} */
    private function thumbnail(GdImage $source, int $width, int $height): array
    {
        $maximum = $this->configuration->thumbnailMaxSize();
        $scale = min(1, $maximum / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $thumbnail = imagecreatetruecolor($targetWidth, $targetHeight);

        if (! $thumbnail instanceof GdImage) {
            throw new RuntimeException('A media thumbnail canvas could not be created.');
        }

        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        $transparent = imagecolorallocatealpha($thumbnail, 0, 0, 0, 127);
        imagefill($thumbnail, 0, 0, $transparent);

        if (! imagecopyresampled(
            $thumbnail,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        )) {
            imagedestroy($thumbnail);
            throw new RuntimeException('The media thumbnail could not be generated.');
        }

        return [$thumbnail, $targetWidth, $targetHeight];
    }

    private function encode(GdImage $image, string $mimeType): string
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
            throw ValidationException::withMessages([
                'upload' => 'This image format is not supported by the configured PHP image library.',
            ]);
        }

        return $contents;
    }
}
