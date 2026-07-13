<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Models\Support\SupportTicketAttachment;
use finfo;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportAttachmentPreviewResponseFactory
{
    /**
     * @var array<string, string>
     */
    private const array PREVIEWABLE_IMAGE_MIME_TYPES = [
        'image/gif' => 'gif',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly SupportConfiguration $supportConfig,
        private readonly FilesystemFactory $filesystems,
    ) {}

    /**
     * Stream one support attachment inline only when its hot-storage file still exists and is previewable.
     */
    public function streamInlineImage(SupportTicketAttachment $attachment): StreamedResponse
    {
        abort_if($attachment->wasRemovedByRetention(), 404);

        $disk = $this->filesystems->disk($this->supportConfig->attachmentDisk());
        $path = $this->resolveExistingPath($disk, (string) $attachment->path);

        if ($path === null) {
            abort(404);
        }

        if ($this->isTooLargeForPreview($disk, $path, $attachment)) {
            abort(404);
        }

        $mimeType = $this->resolvePreviewMimeType($disk, $path, $attachment);

        if ($mimeType === null) {
            abort(404);
        }

        if (! $this->fileContentMatchesMimeType($disk, $path, $mimeType)) {
            abort(404);
        }

        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            abort(404);
        }

        $fileName = str_replace(['"', "\r", "\n"], '', $attachment->original_name);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => (string) $attachment->size_bytes,
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Tolerate small path-format differences between stored metadata and disk-relative storage paths.
     */
    private function resolveExistingPath(mixed $disk, string $storedPath): ?string
    {
        $trimmedPath = ltrim($storedPath, '/');

        $candidates = array_values(array_unique(array_filter([
            $storedPath,
            $trimmedPath,
            str_starts_with($trimmedPath, 'private/') ? substr($trimmedPath, 8) : null,
            str_starts_with($trimmedPath, 'app/private/') ? substr($trimmedPath, 12) : null,
        ])));

        foreach ($candidates as $candidate) {
            if ($disk->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isTooLargeForPreview(mixed $disk, string $path, SupportTicketAttachment $attachment): bool
    {
        $maxPreviewBytes = $this->supportConfig->attachmentPreviewMaxFileSizeKilobytes() * 1024;
        $storedSize = (int) $attachment->size_bytes;

        if ($storedSize > $maxPreviewBytes) {
            return true;
        }

        $detectedSize = $disk->size($path);

        return is_numeric($detectedSize) && (int) $detectedSize > $maxPreviewBytes;
    }

    /**
     * Trust detected filesystem MIME first and only use metadata fallback when detection is unavailable.
     */
    private function resolvePreviewMimeType(mixed $disk, string $path, SupportTicketAttachment $attachment): ?string
    {
        $detectedMimeType = $disk->mimeType($path);

        if (is_string($detectedMimeType) && $detectedMimeType !== '') {
            return $this->isAllowedImageMimeType($detectedMimeType) ? $detectedMimeType : null;
        }

        $storedMimeType = (string) $attachment->mime_type;

        if (! $this->isAllowedImageMimeType($storedMimeType)) {
            return null;
        }

        $fallbackPath = $attachment->original_name !== '' ? $attachment->original_name : $path;
        $extension = strtolower(pathinfo($fallbackPath, PATHINFO_EXTENSION));

        return $this->extensionMatchesMimeType($extension, $storedMimeType) ? $storedMimeType : null;
    }

    private function isAllowedImageMimeType(string $mimeType): bool
    {
        return array_key_exists($mimeType, self::PREVIEWABLE_IMAGE_MIME_TYPES);
    }

    private function extensionMatchesMimeType(string $extension, string $mimeType): bool
    {
        $expectedExtension = self::PREVIEWABLE_IMAGE_MIME_TYPES[$mimeType] ?? null;

        if ($expectedExtension === null) {
            return false;
        }

        if ($mimeType === 'image/jpeg') {
            return in_array($extension, ['jpg', 'jpeg'], true);
        }

        return $extension === $expectedExtension;
    }

    private function fileContentMatchesMimeType(mixed $disk, string $path, string $mimeType): bool
    {
        $contents = $disk->get($path);

        if (! is_string($contents)) {
            return false;
        }

        $detectedMimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (! is_string($detectedMimeType)) {
            return false;
        }

        return $detectedMimeType === $mimeType;
    }
}
