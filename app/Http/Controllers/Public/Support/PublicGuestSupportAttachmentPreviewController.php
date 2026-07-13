<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Support\SupportConfiguration;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Models\Support\SupportTicketAttachment;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class PublicGuestSupportAttachmentPreviewController
{
    public function __invoke(
        SupportTicketAttachment $attachment,
        string $token,
        FilesystemFactory $filesystems,
        SupportConfiguration $supportConfig,
        SupportGuestThreadAccessManager $guestLinks,
    ): Response {
        try {
            $guestLinks->resolve($attachment->ticket, $token);
        } catch (ValidationException) {
            abort(404);
        }

        abort_if($attachment->wasRemovedByRetention(), 404);

        $disk = $filesystems->disk($supportConfig->attachmentDisk());

        abort_unless($disk->exists($attachment->path), 404);

        return new Response(
            $disk->get($attachment->path),
            200,
            [
                'Content-Type' => $attachment->mime_type !== '' ? $attachment->mime_type : 'application/octet-stream',
                'Cache-Control' => 'private, max-age=300',
                'Content-Length' => (string) $attachment->size_bytes,
            ],
        );
    }
}
