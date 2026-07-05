<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Support\SupportTicketStatus;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;

class ChangeSupportTicketStatus
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly RecordAdminUserActivity $recordAdminUserActivity,
    ) {}

    /**
     * Change support ticket status through one audited application action.
     *
     * @throws ValidationException
     */
    public function change(AdminUser $actor, SupportTicket $ticket, string $status): SupportTicket
    {
        $validated = $this->validationFactory->make(
            ['status' => $status],
            [
                'status' => [
                    'required',
                    'string',
                    Rule::in(array_map(
                        static fn (SupportTicketStatus $status): string => $status->value,
                        SupportTicketStatus::cases(),
                    )),
                ],
            ],
        )->validate();

        $fromStatus = $ticket->getRawOriginal('status');
        $toStatus = (string) $validated['status'];

        $ticket->forceFill([
            'status' => $toStatus,
            'closed_at' => in_array($toStatus, [SupportTicketStatus::Resolved->value, SupportTicketStatus::Closed->value], true)
                ? now()
                : null,
        ]);
        $ticket->save();

        $this->recordAdminUserActivity->record(
            $actor,
            AdminUserActivityType::SupportTicketStatusChanged,
            'support_ticket',
            $ticket->getKey(),
            [
                'support_ticket_id' => $ticket->getKey(),
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'category' => $ticket->getRawOriginal('category'),
                'target_public_user_id' => $ticket->public_user_id,
            ],
        );

        return $ticket->refresh();
    }
}
