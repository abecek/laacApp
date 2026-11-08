<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

use App\Domain\Support\SupportTicketCategoryKey;

final readonly class SupportTicketTemplateData
{
    public function __construct(
        public string $subject,
        public string $message,
        public SupportTicketCategoryKey $category = SupportTicketCategoryKey::General,
    ) {}
}
