<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

use App\Models\AdminUser;
use App\Models\Support\SupportTicket;

final readonly class AssignSupportTicketData
{
    public function __construct(
        public AdminUser $actor,
        public SupportTicket $ticket,
        public ?AdminUser $assignedAdminUser,
    ) {}
}
