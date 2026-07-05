<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

use App\Models\User;
use Illuminate\Http\UploadedFile;

final readonly class CreateSupportTicketData
{
    /**
     * @param  list<UploadedFile>  $attachmentFiles
     */
    public function __construct(
        public ?User $publicUser,
        public string $category,
        public string $subject,
        public string $messageBody,
        public ?string $contactEmail,
        public ?int $gamePositionX,
        public ?int $gamePositionY,
        public ?int $gamePositionZ,
        public array $attachmentFiles,
        public ?string $captchaResponse,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {}
}
