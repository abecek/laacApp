<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Support\Data\AddSupportTicketInternalNoteData;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Support\SupportMessageAuthorType;
use App\Models\Support\SupportTicketMessage;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\ValidationException;

class AddSupportTicketInternalNote
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly RecordAdminUserActivity $activityRecorder,
    ) {}

    /**
     * Append an admin-only internal note without exposing it to public ticket views.
     *
     * @throws ValidationException
     */
    public function add(AddSupportTicketInternalNoteData $data): SupportTicketMessage
    {
        $this->validationFactory->make([
            'body' => $data->body,
        ], [
            'body' => ['required', 'string', 'min:2', 'max:5000'],
        ])->validate();

        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $data->ticket->getKey(),
            'author_type' => SupportMessageAuthorType::AdminUser,
            'author_public_user_id' => null,
            'author_admin_user_id' => $data->actor->getKey(),
            'body' => trim($data->body),
            'is_internal_note' => true,
        ]);

        $data->ticket->forceFill([
            'last_activity_at' => now(),
        ])->save();

        $this->activityRecorder->record(
            $data->actor,
            AdminUserActivityType::SupportTicketInternalNoteCreated,
            'support_ticket',
            $data->ticket->getKey(),
            [
                'support_ticket_id' => $data->ticket->getKey(),
                'category' => $data->ticket->getRawOriginal('category'),
                'target_public_user_id' => $data->ticket->public_user_id,
            ],
        );

        return $message;
    }
}
