<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\Data\StoredSupportAttachmentData;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class ReplyToSupportTicket
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly RecordAdminUserActivity $activityRecorder,
        private readonly SupportConfiguration $supportConfig,
        private readonly SupportRateLimiter $rateLimiter,
        private readonly StoreSupportAttachments $attachmentStore,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * Append a reply from either an authenticated public user or an admin and update workflow timestamps.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function reply(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $this->validate($data);

        if ($data->publicUser !== null) {
            return $this->replyAsPublicUser($data);
        }

        if ($data->adminUser === null) {
            throw ValidationException::withMessages([
                'reply' => 'A support reply requires a public user or admin actor.',
            ]);
        }

        return $this->replyAsAdmin($data);
    }

    /**
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function validate(ReplyToSupportTicketData $data): void
    {
        $validator = $this->validationFactory->make([
            'body' => $data->body,
            'attachmentFiles' => $data->attachmentFiles,
        ], [
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'attachmentFiles' => ['array', 'max:'.$this->supportConfig->attachmentMaxFiles()],
            'attachmentFiles.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'max:'.$this->supportConfig->attachmentMaxFileSizeKilobytes(),
            ],
        ]);

        $validator->after(function ($validator) use ($data): void {
            if ($data->publicUser !== null && ! $this->supportConfig->attachmentsEnabled() && $data->attachmentFiles !== []) {
                $validator->errors()->add('attachmentFiles', 'Support attachments are currently disabled.');
            }

            if ($data->publicUser === null && $data->attachmentFiles !== []) {
                $validator->errors()->add('attachmentFiles', 'Attachments are only supported for public-user replies.');
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function replyAsPublicUser(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $ticket = $data->ticket;
        $publicUser = $data->publicUser;

        if ((int) $ticket->public_user_id !== (int) $publicUser->getKey()) {
            throw ValidationException::withMessages([
                'reply' => 'You may only reply to your own support tickets.',
            ]);
        }

        if ($ticket->getRawOriginal('status') === SupportTicketStatus::Closed->value) {
            throw ValidationException::withMessages([
                'reply' => 'Closed tickets cannot receive new replies.',
            ]);
        }

        $this->ensureConsecutivePublicReplyLimitIsNotExceeded($ticket);

        $this->rateLimiter->ensurePublicReplyIsAllowed($publicUser);

        $storedFiles = [];

        try {
            /** @var SupportTicketMessage $message */
            $message = $this->database->connection('app')->transaction(function () use ($data, $ticket, $publicUser, &$storedFiles): SupportTicketMessage {
                $message = SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'author_type' => SupportMessageAuthorType::PublicUser,
                    'author_public_user_id' => $publicUser->getKey(),
                    'author_admin_user_id' => null,
                    'body' => trim($data->body),
                    'is_internal_note' => false,
                ]);

                $storedFiles = $this->attachmentStore->storeForTicket((int) $ticket->getKey(), $data->attachmentFiles);

                $this->createAttachmentRows($ticket->getKey(), $message->getKey(), $publicUser->getKey(), $storedFiles);

                $ticket->forceFill([
                    'status' => SupportTicketStatus::WaitingAdmin,
                    'last_public_reply_at' => now(),
                    'last_activity_at' => now(),
                    'closed_at' => null,
                ])->save();

                return $message;
            });
        } catch (Throwable $exception) {
            $this->attachmentStore->deleteStoredFiles($storedFiles);

            throw $exception;
        }

        $this->rateLimiter->hitPublicReply($publicUser);

        return $message;
    }

    /**
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function ensureConsecutivePublicReplyLimitIsNotExceeded($ticket): void
    {
        $replyLimit = $this->supportConfig->publicThreadMaxConsecutivePublicReplies();

        if ($replyLimit === 0) {
            return;
        }

        $replyCount = 0;
        $recentMessages = $ticket->messages()
            ->where('is_internal_note', false)
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['author_type']);

        foreach ($recentMessages as $recentMessage) {
            if ($recentMessage->getRawOriginal('author_type') === SupportMessageAuthorType::AdminUser->value) {
                break;
            }

            if ($recentMessage->getRawOriginal('author_type') !== SupportMessageAuthorType::PublicUser->value) {
                continue;
            }

            $replyCount++;

            if ($replyCount >= $replyLimit) {
                throw ValidationException::withMessages([
                    'reply' => sprintf(
                        'Please wait for a support reply before sending more messages. '.
                        'The limit is %d consecutive replies.',
                        $replyLimit,
                    ),
                ]);
            }
        }
    }

    private function replyAsAdmin(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $ticket = $data->ticket;

        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => SupportMessageAuthorType::AdminUser,
            'author_public_user_id' => null,
            'author_admin_user_id' => $data->adminUser->getKey(),
            'body' => trim($data->body),
            'is_internal_note' => false,
        ]);

        $ticket->forceFill([
            'status' => SupportTicketStatus::WaitingUser,
            'last_admin_reply_at' => now(),
            'last_activity_at' => now(),
            'closed_at' => null,
        ])->save();

        $this->activityRecorder->record(
            $data->adminUser,
            AdminUserActivityType::SupportTicketAdminReplied,
            'support_ticket',
            $ticket->getKey(),
            [
                'support_ticket_id' => $ticket->getKey(),
                'category' => $ticket->getRawOriginal('category'),
                'to_status' => SupportTicketStatus::WaitingUser->value,
                'target_public_user_id' => $ticket->public_user_id,
            ],
        );

        if ($ticket->publicUser instanceof User) {
            $this->rateLimiter->clearPublicReply($ticket->publicUser);
        }

        return $message;
    }

    /**
     * @param  list<StoredSupportAttachmentData>  $storedFiles
     */
    private function createAttachmentRows(int $ticketId, int $messageId, int $publicUserId, array $storedFiles): void
    {
        foreach ($storedFiles as $storedFile) {
            SupportTicketAttachment::query()->create([
                'support_ticket_id' => $ticketId,
                'support_ticket_message_id' => $messageId,
                'uploaded_by_public_user_id' => $publicUserId,
                'path' => $storedFile->path,
                'original_name' => $storedFile->originalName,
                'mime_type' => $storedFile->mimeType,
                'size_bytes' => $storedFile->sizeBytes,
            ]);
        }
    }
}
