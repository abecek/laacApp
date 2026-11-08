<?php

declare(strict_types=1);

namespace App\Application\Support\Contracts;

use App\Application\Support\Data\SupportTicketTemplateData;
use App\Models\User;
use Illuminate\Database\QueryException;

interface SupportTicketTemplateInterface
{
    /**
     * Build editable content from authorized server-side context; return null for unavailable or foreign records.
     *
     * @throws QueryException If template context cannot be read.
     */
    public function forUser(User $user, string $context): ?SupportTicketTemplateData;
}
