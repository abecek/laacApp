<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Support\SupportConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\Support\SupportTicketAttachment;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class AdminSupportTicketAttachmentPreviewController
{
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly AdminPermissionChecker $permissionChecker,
        private readonly SupportConfiguration $supportConfiguration,
        private readonly FilesystemFactory $filesystemFactory,
    ) {}

    /**
     * Stream one support attachment inline only for authorized admins and only when the stored file is previewable.
     */
    public function __invoke(SupportTicketAttachment $attachment): StreamedResponse
    {
        $adminUser = $this->authFactory->guard('admin')->user();

        abort_unless($adminUser instanceof AdminUser, 403);
        abort_unless($this->permissionChecker->can($adminUser, AdminPermissionKey::SupportTicketsView), 403);

        $disk = $this->filesystemFactory->disk($this->supportConfiguration->attachmentDisk());
        $path = $this->resolveExistingPath($disk, (string) $attachment->path);

        if ($path === null) {
            abort(404);
        }

        $mimeType = $this->resolvePreviewMimeType($disk, $path, $attachment);

        if (! str_starts_with($mimeType, 'image/')) {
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
    private function resolveExistingPath($disk, string $storedPath): ?string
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

    /**
     * Prefer the filesystem-detected MIME type and fall back to a safe extension map for older rows.
     */
    private function resolvePreviewMimeType($disk, string $path, SupportTicketAttachment $attachment): string
    {
        $detectedMimeType = $disk->mimeType($path);

        if (is_string($detectedMimeType) && str_starts_with($detectedMimeType, 'image/')) {
            return $detectedMimeType;
        }

        $storedMimeType = (string) $attachment->mime_type;

        if (str_starts_with($storedMimeType, 'image/')) {
            return $storedMimeType;
        }

        $extension = strtolower(pathinfo($attachment->original_name !== '' ? $attachment->original_name : $path, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
