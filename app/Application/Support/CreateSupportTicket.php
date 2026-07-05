<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\CreateSupportTicketData;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use Illuminate\Database\DatabaseManager;
use Throwable;

class CreateSupportTicket
{
    public function __construct(
        private readonly SupportTicketCreationValidator $validator,
        private readonly SupportCaptchaPlaceholderValidator $captchaValidator,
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
        $this->captchaValidator->validate($data);
        $this->rateLimiter->ensureTicketCreationIsAllowed($data);

        $storedFiles = [];

        try {
            /** @var SupportTicket $ticket */
            $ticket = $this->database->connection('app')->transaction(function () use ($data, &$storedFiles): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'public_user_id' => $data->publicUser?->getKey(),
                    'category' => $data->category,
                    'status' => SupportTicketStatus::Open,
                    'priority' => SupportTicketPriority::Normal,
                    'subject' => trim($data->subject),
                    'contact_email' => $this->normalizedContactEmail($data->contactEmail),
                    'contact_email_hash' => $this->contactEmailHash($data->contactEmail),
                    'game_position_x' => $data->gamePositionX,
                    'game_position_y' => $data->gamePositionY,
                    'game_position_z' => $data->gamePositionZ,
                ]);

                $message = SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'author_type' => $data->publicUser === null
                        ? SupportMessageAuthorType::Guest
                        : SupportMessageAuthorType::PublicUser,
                    'author_public_user_id' => $data->publicUser?->getKey(),
                    'author_admin_user_id' => null,
                    'body' => trim($data->messageBody),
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
        $normalizedContactEmail = $this->normalizedContactEmail($contactEmail);

        return $normalizedContactEmail === null ? null : hash('sha256', $normalizedContactEmail);
    }
}
