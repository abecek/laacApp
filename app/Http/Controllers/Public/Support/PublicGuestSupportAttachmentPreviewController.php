<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Support\Exceptions\InvalidSupportGuestThreadAccessException;
use App\Application\Support\SupportAttachmentPreviewResponseFactory;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class PublicGuestSupportAttachmentPreviewController
{
    public function __invoke(
        SupportTicket $ticket,
        string $token,
        SupportTicketAttachment $attachment,
        SupportGuestThreadAccessManager $guestLinks,
        SupportAttachmentPreviewResponseFactory $previewResponses,
    ): StreamedResponse {
        abort_unless((int) $attachment->support_ticket_id === (int) $ticket->getKey(), 404);

        try {
            $guestLinks->resolve($ticket, $token);
        } catch (InvalidSupportGuestThreadAccessException) {
            abort(404);
        }

        return $previewResponses->streamInlineImage($attachment);
    }
}
