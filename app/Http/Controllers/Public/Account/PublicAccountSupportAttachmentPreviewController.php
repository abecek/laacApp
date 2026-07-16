<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Support\SupportAttachmentPreviewResponseFactory;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Support\SupportTicketAttachment;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class PublicAccountSupportAttachmentPreviewController
{
    public function __construct(
        private readonly SupportAttachmentPreviewResponseFactory $previewResponses,
    ) {}

    /**
     * Stream one support attachment inline only for the authenticated ticket owner and only for previewable images.
     */
    public function __invoke(Request $request, SupportTicketAttachment $attachment): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $ticket = $attachment->ticket()->first();

        abort_unless(
            $ticket !== null
            && (int) $ticket->public_user_id === (int) $user->getKey()
            && $ticket->public_access_mode === SupportTicketPublicAccessMode::AccountUser,
            404,
        );

        return $this->previewResponses->streamInlineImage($attachment);
    }
}
