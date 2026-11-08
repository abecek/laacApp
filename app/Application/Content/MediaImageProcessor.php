<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\ProcessedMediaImageData;
use App\Application\Media\Data\ImageUploadPolicy;
use App\Application\Media\RasterImageCodec;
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
        private RasterImageCodec $codec,
    ) {}

    /**
     * Decode and re-encode an uploaded image, stripping metadata and producing a bounded thumbnail.
     *
     * @throws ValidationException If the uploaded raster violates media limits or cannot be decoded/encoded.
     * @throws RuntimeException If a thumbnail cannot be allocated or resampled.
     */
    public function process(UploadedFile $file): ProcessedMediaImageData
    {
        [$image, $mimeType, $width, $height] = $this->codec->decode($file, new ImageUploadPolicy(
            $this->configuration->maxFileSizeKilobytes() * 1024,
            $this->configuration->maxWidth(), $this->configuration->maxHeight(),
            $this->configuration->maxPixels(), $this->configuration->acceptedMimeTypes(), rejectAnimation: false,
        ));

        try {
            $originalContents = $this->codec->encode($image, $mimeType);
            [$thumbnail, $thumbnailWidth, $thumbnailHeight] = $this->thumbnail($image, $width, $height);

            try {
                $thumbnailContents = $this->codec->encode($thumbnail, $mimeType);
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

    /**
     * Preserve alpha while producing a thumbnail without upscaling smaller images.
     *
     * @return array{GdImage,int,int}
     *
     * @throws RuntimeException If GD cannot allocate or resample the thumbnail.
     */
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
}
