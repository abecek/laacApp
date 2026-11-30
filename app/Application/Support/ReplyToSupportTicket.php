<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Media\Rules\MaxUploadSize;
use App\Application\Security\VerifyHumanChallenge;
use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\Data\StoredSupportAttachmentData;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Security\HumanChallengePurpose;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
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
        private readonly SupportTicketNotificationSender $notificationSender,
        private readonly DatabaseManager $database,
        private readonly VerifyHumanChallenge $challengeVerifier,
    ) {}

    /**
     * Append a reply from either an authenticated public user or an admin and update workflow timestamps.
     *
     * @throws ValidationException
     * @throws Throwable
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function reply(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $this->validate($data);

        if ($data->adminUser === null) {
            $this->challengeVerifier->verify(
                $data->humanChallengeToken,
                $data->publicUser === null
                    ? HumanChallengePurpose::SupportTicketReplyGuest
                    : HumanChallengePurpose::SupportTicketReplyAccount,
            );
        }

        if ($data->publicUser !== null) {
            return $this->replyAsPublicUser($data);
        }

        if ($data->adminUser === null) {
            return $this->replyAsGuest($data);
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
            'moveTicketToStatus' => $data->moveTicketToStatus,
        ], [
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'attachmentFiles' => ['array', 'max:'.$this->supportConfig->attachmentMaxFiles()],
            'moveTicketToStatus' => [
                'nullable',
                'string',
                Rule::in([
                    SupportTicketStatus::WaitingUser->value,
                    SupportTicketStatus::Resolved->value,
                    SupportTicketStatus::Rejected->value,
                    SupportTicketStatus::Duplicated->value,
                ]),
            ],
            'attachmentFiles.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                new MaxUploadSize($this->supportConfig->attachmentMaxFileSizeBytes()),
            ],
        ], SupportValidationMessages::getMessages(), [
            'body' => __('Message'),
            'attachmentFiles' => __('Attachments'),
            'attachmentFiles.*' => __('Attachment'),
        ]);

        $validator->after(function ($validator) use ($data): void {
            if ($data->publicUser !== null &&
                ! $this->supportConfig->attachmentsEnabled() &&
                $data->attachmentFiles !== []
            ) {
                $validator->errors()->add('attachmentFiles', 'Support attachments are currently disabled.');
            }

            if ($data->publicUser === null &&
                $data->attachmentFiles !== []
            ) {
                $validator->errors()->add('attachmentFiles', 'Attachments are only supported for public-user replies.');
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * @throws ValidationException
     * @throws Throwable
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function replyAsPublicUser(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $ticket = $data->ticket;
        $publicUser = $data->publicUser;

        if (
            (int) $ticket->public_user_id !== (int) $publicUser->getKey()
            || $ticket->public_access_mode !== SupportTicketPublicAccessMode::AccountUser
        ) {
            throw ValidationException::withMessages([
                'reply' => 'You may only reply to your own support tickets.',
            ]);
        }

        $ticketStatus = SupportTicketStatus::from((string) $ticket->getRawOriginal('status'));

        if ($ticketStatus->blocksReplies()) {
            throw ValidationException::withMessages([
                'reply' => 'This support ticket cannot receive new replies in its current status.',
            ]);
        }

        $this->ensureConsecutivePublicReplyLimitIsNotExceeded($ticket, SupportMessageAuthorType::PublicUser);

        $this->rateLimiter->ensurePublicReplyIsAllowed($publicUser);

        $storedFiles = [];

        try {
            /** @var SupportTicketMessage $message */
            $message = $this->database->connection('app')->transaction(
                function () use ($data, $ticket, $publicUser, &$storedFiles): SupportTicketMessage {
                    $message = SupportTicketMessage::query()->create([
                        'support_ticket_id' => $ticket->getKey(),
                        'author_type' => SupportMessageAuthorType::PublicUser,
                        'author_public_user_id' => $publicUser->getKey(),
                        'author_admin_user_id' => null,
                        'body' => trim($data->body),
                        'is_internal_note' => false,
                    ]);

                    $storedFiles = $this->attachmentStore->storeForTicket(
                        (int) $ticket->getKey(),
                        $data->attachmentFiles
                    );

                    $this->createAttachmentRows(
                        $ticket->getKey(),
                        $message->getKey(),
                        $publicUser->getKey(),
                        $storedFiles
                    );

                    $ticket->forceFill(
                        [
                            'status' => SupportTicketStatus::WaitingAdmin,
                            'last_public_reply_at' => now(),
                            'last_activity_at' => now(),
                            'closed_at' => null,
                        ],
                    )->save();

                    return $message;
                }
            );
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
    private function ensureConsecutivePublicReplyLimitIsNotExceeded(
        SupportTicket $ticket,
        SupportMessageAuthorType $authorType,
    ): void {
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

            if ($recentMessage->getRawOriginal('author_type') !== $authorType->value) {
                continue;
            }

            $replyCount++;

            if ($replyCount >= $replyLimit) {
                throw ValidationException::withMessages([
                    'reply' => __(
                        'Please wait for a support reply before sending more messages. '.
                        'The limit is :limit consecutive replies.',
                        ['limit' => $replyLimit],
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
            'email_delivery_status' => SupportTicketEmailDeliveryStatus::NotSent,
        ]);

        $targetStatus = $this->adminReplyStatus($data);

        $ticket->forceFill(
            [
                'status' => $targetStatus,
                'last_admin_reply_at' => now(),
                'last_activity_at' => now(),
                'closed_at' => $targetStatus->closesThread() ? now() : null,
            ],
        )->save();

        if (
            $ticket->publicUser instanceof User
            && $ticket->public_access_mode === SupportTicketPublicAccessMode::AccountUser
        ) {
            $this->rateLimiter->clearPublicReply($ticket->publicUser);
        }

        if ($ticket->public_user_id === null || $ticket->public_access_mode === SupportTicketPublicAccessMode::ExternalSecurityReporter) {
            $this->rateLimiter->clearGuestReply($ticket);
        }

        $this->activityRecorder->record(
            $data->adminUser,
            AdminUserActivityType::SupportTicketAdminReplied,
            'support_ticket',
            $ticket->getKey(),
            [
                'support_ticket_id' => $ticket->getKey(),
                'category' => $ticket->getRawOriginal('category'),
                'to_status' => $targetStatus->value,
                'target_public_user_id' => $ticket->public_user_id,
            ],
        );

        if (! $data->notificationMode->shouldSendEmail()) {
            $message->forceFill([
                'email_delivery_status' => SupportTicketEmailDeliveryStatus::EmailSkipped,
            ])->save();

            return $message;
        }

        if ($ticket->publicUser instanceof User) {
            $message->forceFill([
                'email_delivery_status' => $this->notificationSender
                    ->sendAdminReplyNotification($ticket->refresh()->load('publicUser')),
            ])->save();

            return $message;
        }

        $message->forceFill([
            'email_delivery_status' => $this->notificationSender
                ->sendAdminReplyNotification($ticket->refresh()->load('publicUser')),
        ])->save();

        return $message;
    }

    /**
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function replyAsGuest(ReplyToSupportTicketData $data): SupportTicketMessage
    {
        $ticket = $data->ticket;

        if ($ticket->public_user_id !== null && ! $this->allowsExternalGuestReplies($ticket)) {
            throw ValidationException::withMessages([
                'reply' => 'Guest replies are only available for guest support tickets.',
            ]);
        }

        $ticketStatus = SupportTicketStatus::from((string) $ticket->getRawOriginal('status'));

        if ($ticketStatus->blocksReplies()) {
            throw ValidationException::withMessages([
                'reply' => 'This support ticket cannot receive new replies in its current status.',
            ]);
        }

        if ($data->attachmentFiles !== []) {
            throw ValidationException::withMessages([
                'attachmentFiles' => 'Guests cannot upload support attachments.',
            ]);
        }

        $authorType = $this->guestReplyAuthorType($ticket);

        $this->ensureConsecutivePublicReplyLimitIsNotExceeded($ticket, $authorType);
        $this->rateLimiter->ensureGuestReplyIsAllowed($ticket);

        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => $authorType,
            'author_public_user_id' => null,
            'author_admin_user_id' => null,
            'body' => trim($data->body),
            'is_internal_note' => false,
        ]);

        $ticket->forceFill(
            [
                'status' => SupportTicketStatus::WaitingAdmin,
                'last_public_reply_at' => now(),
                'last_activity_at' => now(),
                'closed_at' => null,
            ],
        )->save();

        $this->rateLimiter->hitGuestReply($ticket);

        return $message;
    }

    private function allowsExternalGuestReplies(SupportTicket $ticket): bool
    {
        return $ticket->category->allowsExternalGuestThreadAccess()
            && $ticket->public_access_mode === SupportTicketPublicAccessMode::ExternalSecurityReporter;
    }

    private function guestReplyAuthorType(SupportTicket $ticket): SupportMessageAuthorType
    {
        if ($ticket->public_access_mode === SupportTicketPublicAccessMode::ExternalSecurityReporter) {
            return SupportMessageAuthorType::ExternalSecurityReporter;
        }

        return SupportMessageAuthorType::Guest;
    }

    /**
     * Resolve the post-reply status from validated input while trusting the ticket enum cast for the fallback value.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function adminReplyStatus(ReplyToSupportTicketData $data): SupportTicketStatus
    {
        if ($data->moveTicketToStatus === null) {
            return $data->ticket->status;
        }

        return SupportTicketStatus::from($data->moveTicketToStatus);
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
