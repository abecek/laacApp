<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketStatus;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChangeSupportTicketStatus
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly RecordAdminUserActivity $activityRecorder,
        private readonly SupportTicketNotificationSender $notificationSender,
    ) {}

    /**
     * Change support ticket workflow metadata through one audited application action.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function change(
        AdminUser $actor,
        SupportTicket $ticket,
        string $status,
        string $category,
        ?string $priority,
    ): SupportTicket {
        $validated = $this->validationFactory->make(
            [
                'status' => $status,
                'category' => $category,
                'priority' => $priority,
            ],
            [
                'status' => [
                    'required',
                    'string',
                    Rule::in(array_map(
                        static fn (SupportTicketStatus $status): string => $status->value,
                        SupportTicketStatus::cases(),
                    )),
                ],
                'category' => [
                    'required',
                    'string',
                    Rule::in(array_map(
                        static fn (SupportTicketCategoryKey $category): string => $category->value,
                        SupportTicketCategoryKey::cases(),
                    )),
                ],
                'priority' => [
                    'nullable',
                    'string',
                    Rule::in(array_map(
                        static fn (SupportTicketPriority $priority): string => $priority->value,
                        SupportTicketPriority::cases(),
                    )),
                ],
            ],
        )->validate();

        $fromStatus = $ticket->getRawOriginal('status');
        $fromCategory = $ticket->getRawOriginal('category');
        $fromPriority = $ticket->getRawOriginal('priority');
        $toStatus = (string) $validated['status'];
        $toCategory = (string) $validated['category'];
        $toPriority = $validated['priority'] !== null ? (string) $validated['priority'] : null;

        $targetStatus = SupportTicketStatus::from($toStatus);

        $ticket->forceFill([
            'status' => $toStatus,
            'category' => $toCategory,
            'priority' => $toPriority,
            'closed_at' => $targetStatus->closesThread() ? now() : null,
            'last_activity_at' => now(),
        ]);
        $ticket->save();

        $this->activityRecorder->record(
            $actor,
            AdminUserActivityType::SupportTicketStatusChanged,
            'support_ticket',
            $ticket->getKey(),
            [
                'support_ticket_id' => $ticket->getKey(),
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'from_category' => $fromCategory,
                'to_category' => $toCategory,
                'from_priority' => $fromPriority,
                'to_priority' => $toPriority,
                'category' => $toCategory,
                'target_public_user_id' => $ticket->public_user_id,
            ],
        );

        if ($targetStatus->sendsStatusChangedNotification()) {
            $this->notificationSender->sendStatusChangedNotification($ticket->refresh()->load('publicUser'));
        }

        return $ticket->refresh();
    }
}
