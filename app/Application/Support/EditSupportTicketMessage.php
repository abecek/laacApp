<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Support\SupportMessageAuthorType;
use App\Models\AdminUser;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class EditSupportTicketMessage
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly SupportConfiguration $supportConfig,
        private readonly RecordAdminUserActivity $activityRecorder,
    ) {}

    /**
     * @throws ValidationException
     */
    public function editByPublicUser(SupportTicketMessage $message, User $actor, string $body): SupportTicketMessage
    {
        $this->validateBody($body);
        $this->ensureEditableByPublicUser($message, $actor);

        $message->forceFill([
            'body' => trim($body),
            'edited_at' => now(),
        ])->save();

        return $message->refresh();
    }

    /**
     * @throws ValidationException
     */
    public function editByAdmin(SupportTicketMessage $message, AdminUser $actor, string $body): SupportTicketMessage
    {
        $this->validateBody($body);
        $this->ensureEditableByAdmin($message, $actor);

        $message->forceFill([
            'body' => trim($body),
            'edited_at' => now(),
        ])->save();

        $this->activityRecorder->record(
            $actor,
            AdminUserActivityType::SupportTicketAdminReplyEdited,
            'support_ticket',
            $message->support_ticket_id,
            [
                'support_ticket_id' => $message->support_ticket_id,
                'support_ticket_message_id' => $message->getKey(),
                'category' => $message->ticket->getRawOriginal('category'),
                'target_public_user_id' => $message->ticket->public_user_id,
            ],
        );

        return $message->refresh();
    }

    /**
     * @throws ValidationException
     */
    public function ensureEditableByPublicUser(SupportTicketMessage $message, User $actor): void
    {
        $this->ensureEditable(
            $message,
            SupportMessageAuthorType::PublicUser,
            (int) $actor->getKey(),
            (int) $message->author_public_user_id,
            $this->supportConfig->publicMessageEditWindowSeconds(),
        );
    }

    /**
     * @throws ValidationException
     */
    public function ensureEditableByAdmin(SupportTicketMessage $message, AdminUser $actor): void
    {
        $this->ensureAdminLastReply($message, $actor);

        $this->ensureEditable(
            $message,
            SupportMessageAuthorType::AdminUser,
            (int) $actor->getKey(),
            (int) $message->author_admin_user_id,
            $this->supportConfig->adminMessageEditWindowSeconds(),
        );
    }

    /**
     * @throws ValidationException
     */
    private function ensureEditable(
        SupportTicketMessage $message,
        SupportMessageAuthorType $authorType,
        int $actorId,
        int $messageActorId,
        int $editWindowSeconds,
    ): void {
        if ($message->is_internal_note) {
            throw ValidationException::withMessages([
                'body' => 'Internal notes cannot be edited.',
            ]);
        }

        if ($editWindowSeconds === 0) {
            throw ValidationException::withMessages([
                'body' => 'Support message editing is currently disabled.',
            ]);
        }

        if ($message->getRawOriginal('author_type') !== $authorType->value || $actorId !== $messageActorId) {
            throw ValidationException::withMessages([
                'body' => 'You may edit only your own last support message.',
            ]);
        }

        if ($message->created_at === null || $message->created_at->lt(now()->subSeconds($editWindowSeconds))) {
            throw ValidationException::withMessages([
                'body' => 'The support message edit window has expired.',
            ]);
        }

        if ($authorType === SupportMessageAuthorType::AdminUser) {
            return;
        }

        $latestMessageId = SupportTicketMessage::query()
            ->where('support_ticket_id', $message->support_ticket_id)
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('id');

        if ((int) $latestMessageId !== (int) $message->getKey()) {
            throw ValidationException::withMessages([
                'body' => 'Only the latest support message in the thread can be edited.',
            ]);
        }
    }

    /**
     * Keep admin editing scoped to the actor's latest public-facing admin reply instead of the latest thread event.
     *
     * @throws ValidationException
     */
    private function ensureAdminLastReply(SupportTicketMessage $message, AdminUser $actor): void
    {
        $latestAdminReplyId = SupportTicketMessage::query()
            ->where('support_ticket_id', $message->support_ticket_id)
            ->where('author_type', SupportMessageAuthorType::AdminUser->value)
            ->where('author_admin_user_id', $actor->getKey())
            ->where('is_internal_note', false)
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('id');

        if ((int) $latestAdminReplyId !== (int) $message->getKey()) {
            throw ValidationException::withMessages([
                'body' => 'You may edit only your own latest admin reply.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function validateBody(string $body): void
    {
        $this->validationFactory->make([
            'body' => $body,
        ], [
            'body' => ['required', 'string', 'min:2', 'max:5000'],
        ], SupportValidationMessages::getMessages(), ['body' => __('Message')])->validate();
    }
}
