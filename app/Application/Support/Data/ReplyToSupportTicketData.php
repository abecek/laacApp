<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

use App\Domain\Support\SupportReplyNotificationMode;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Http\UploadedFile;

final readonly class ReplyToSupportTicketData
{
    /**
     * @param  list<UploadedFile>  $attachmentFiles
     */
    public function __construct(
        public SupportTicket $ticket,
        public string $body,
        public array $attachmentFiles = [],
        public SupportReplyNotificationMode $notificationMode = SupportReplyNotificationMode::SendEmail,
        public ?string $moveTicketToStatus = null,
        public ?User $publicUser = null,
        public ?AdminUser $adminUser = null,
        public ?string $ipAddress = null,
        public ?string $humanChallengeToken = null,
    ) {}
}
