<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Support\SupportAttachmentPreviewResponseFactory;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\Support\SupportTicketAttachment;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class AdminSupportTicketAttachmentPreviewController
{
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly AdminPermissionChecker $permissionChecker,
        private readonly SupportAttachmentPreviewResponseFactory $previewResponses,
    ) {}

    /**
     * Stream one support attachment inline only for authorized admins and only when the stored file is previewable.
     */
    public function __invoke(SupportTicketAttachment $attachment): StreamedResponse
    {
        $adminUser = $this->authFactory->guard('admin')->user();

        abort_unless($adminUser instanceof AdminUser, 403);
        abort_unless($this->permissionChecker->can($adminUser, AdminPermissionKey::SupportTicketsView), 403);

        return $this->previewResponses->streamInlineImage($attachment);
    }
}
