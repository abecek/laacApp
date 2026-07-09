<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Support\Data\AssignSupportTicketData;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\Support\SupportTicket;

class AssignSupportTicket
{
    public function __construct(
        private readonly RecordAdminUserActivity $activityRecorder,
    ) {}

    /**
     * Assign or clear the assigned admin owner for one support ticket.
     */
    public function assign(AssignSupportTicketData $data): SupportTicket
    {
        $data->ticket->forceFill([
            'assigned_admin_user_id' => $data->assignedAdminUser?->getKey(),
            'last_activity_at' => now(),
        ])->save();

        $this->activityRecorder->record(
            $data->actor,
            AdminUserActivityType::SupportTicketAssigned,
            'support_ticket',
            $data->ticket->getKey(),
            [
                'support_ticket_id' => $data->ticket->getKey(),
                'category' => $data->ticket->getRawOriginal('category'),
                'target_public_user_id' => $data->ticket->public_user_id,
                'target_admin_user_id' => $data->assignedAdminUser?->getKey(),
            ],
        );

        return $data->ticket->refresh();
    }
}
