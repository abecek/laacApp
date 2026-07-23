<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Security\VerifyHumanChallenge;
use App\Application\Support\Data\CreateSupportTicketData;
use App\Domain\Security\HumanChallengePurpose;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class CreateSupportTicket
{
    public function __construct(
        private readonly SupportTicketCreationValidator $validator,
        private readonly VerifyHumanChallenge $challengeVerifier,
        private readonly SupportRateLimiter $rateLimiter,
        private readonly StoreSupportAttachments $attachmentStore,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * Create a support ticket, its first message, and optional attachment metadata in one application flow.
     *
     * @throws Throwable
     */
    public function create(CreateSupportTicketData $data): SupportTicket
    {
        $this->validator->validate($data);
        $this->rateLimiter->ensureTicketCreationIsAllowed($data);
        $this->challengeVerifier->verify(
            $data->humanChallengeToken,
            $data->publicUser === null
                ? HumanChallengePurpose::SupportTicketCreateGuest
                : HumanChallengePurpose::SupportTicketCreateAccount,
        );

        $storedFiles = [];

        try {
            /** @var SupportTicket $ticket */
            $ticket = $this->database->connection('app')->transaction(function () use ($data, &$storedFiles): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'public_user_id' => $data->publicUser?->getKey(),
                    'assigned_admin_user_id' => null,
                    'category' => $data->category,
                    'status' => SupportTicketStatus::WaitingAdmin,
                    'priority' => null,
                    'subject' => trim($data->subject),
                    'contact_email' => $this->normalizedContactEmail($data->contactEmail),
                    'contact_email_hash' => $this->contactEmailHash($data->contactEmail),
                    'game_position_x' => $data->gamePositionX,
                    'game_position_y' => $data->gamePositionY,
                    'game_position_z' => $data->gamePositionZ,
                    'last_public_reply_at' => now(),
                    'last_admin_reply_at' => null,
                    'last_activity_at' => now(),
                ]);

                $message = SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'author_type' => $data->publicUser === null
                        ? SupportMessageAuthorType::Guest
                        : SupportMessageAuthorType::PublicUser,
                    'author_public_user_id' => $data->publicUser?->getKey(),
                    'author_admin_user_id' => null,
                    'body' => trim($data->messageBody),
                    'is_internal_note' => false,
                ]);

                $storedFiles = $this->attachmentStore->storeForTicket((int) $ticket->getKey(), $data->attachmentFiles);

                foreach ($storedFiles as $storedFile) {
                    SupportTicketAttachment::query()->create([
                        'support_ticket_id' => $ticket->getKey(),
                        'support_ticket_message_id' => $message->getKey(),
                        'uploaded_by_public_user_id' => $data->publicUser?->getKey(),
                        'path' => $storedFile->path,
                        'original_name' => $storedFile->originalName,
                        'mime_type' => $storedFile->mimeType,
                        'size_bytes' => $storedFile->sizeBytes,
                    ]);
                }

                return $ticket->load(['firstMessage.attachments', 'publicUser', 'attachments']);
            });

            $this->rateLimiter->hitTicketCreation($data);

            return $ticket;
        } catch (Throwable $exception) {
            $this->attachmentStore->deleteStoredFiles($storedFiles);

            throw $exception;
        }
    }

    private function normalizedContactEmail(?string $contactEmail): ?string
    {
        if ($contactEmail === null) {
            return null;
        }

        $normalized = strtolower(trim($contactEmail));

        return $normalized === '' ? null : $normalized;
    }

    private function contactEmailHash(?string $contactEmail): ?string
    {
        $email = $this->normalizedContactEmail($contactEmail);

        return $email === null ? null : hash('sha256', $email);
    }
}
