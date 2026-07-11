<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\CreateSupportTicketData;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

class SupportRateLimiter
{
    public function __construct(
        private readonly SupportConfiguration $supportConfig,
    ) {}

    /**
     * Ensure the current guest or authenticated public user can create another support ticket.
     *
     * @throws SupportTicketRateLimitExceededException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function ensureTicketCreationIsAllowed(CreateSupportTicketData $data): void
    {
        if (! $this->supportConfig->ticketsEnabled()) {
            throw new SupportTicketRateLimitExceededException;
        }

        $maximumAttempts = $this->supportConfig->ticketRateLimitMaxAttempts();

        foreach ($this->keysFor($data) as $key) {
            if (RateLimiter::tooManyAttempts($key, $maximumAttempts)) {
                throw new SupportTicketRateLimitExceededException;
            }
        }
    }

    /**
     * Count a successful ticket creation against the current support rate-limit identities.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function hitTicketCreation(CreateSupportTicketData $data): void
    {
        $decaySeconds = $this->supportConfig->ticketRateLimitDecaySeconds();

        foreach ($this->keysFor($data) as $key) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    /**
     * Ensure the authenticated public user can send another support reply.
     *
     * @throws SupportTicketRateLimitExceededException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function ensurePublicReplyIsAllowed(User $publicUser): void
    {
        $maximumAttempts = $this->supportConfig->ticketRateLimitMaxAttempts();

        foreach ($this->publicReplyKeysFor($publicUser) as $key) {
            if (RateLimiter::tooManyAttempts($key, $maximumAttempts)) {
                throw new SupportTicketRateLimitExceededException(
                    'Please wait before sending another support reply.'
                );
            }
        }
    }

    /**
     * Count a successful public reply against the support rate-limit identities.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function hitPublicReply(User $publicUser): void
    {
        $decaySeconds = $this->supportConfig->ticketRateLimitDecaySeconds();

        foreach ($this->publicReplyKeysFor($publicUser) as $key) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    /**
     * Reset authenticated public-user reply throttling after an admin replies in the thread.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function clearPublicReply(User $publicUser): void
    {
        foreach ($this->publicReplyKeysFor($publicUser) as $key) {
            RateLimiter::clear($key);
        }
    }

    /**
     * Ensure the guest email-thread actor can send another support reply.
     *
     * @throws SupportTicketRateLimitExceededException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function ensureGuestReplyIsAllowed(SupportTicket $ticket): void
    {
        $maximumAttempts = $this->supportConfig->ticketRateLimitMaxAttempts();

        foreach ($this->guestReplyKeysFor($ticket) as $key) {
            if (RateLimiter::tooManyAttempts($key, $maximumAttempts)) {
                throw new SupportTicketRateLimitExceededException(
                    'Please wait before sending another support reply.'
                );
            }
        }
    }

    /**
     * Count a successful guest reply against the support rate-limit identities.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function hitGuestReply(SupportTicket $ticket): void
    {
        $decaySeconds = $this->supportConfig->ticketRateLimitDecaySeconds();

        foreach ($this->guestReplyKeysFor($ticket) as $key) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    /**
     * Reset guest reply throttling after an admin replies in the thread.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function clearGuestReply(SupportTicket $ticket): void
    {
        foreach ($this->guestReplyKeysFor($ticket) as $key) {
            RateLimiter::clear($key);
        }
    }

    /**
     * Build support-specific limiter keys for both guest and authenticated flows.
     *
     * @return list<string>
     */
    private function keysFor(CreateSupportTicketData $data): array
    {
        $keys = [];

        if ($data->publicUser !== null) {
            $keys[] = 'support:tickets:user:'.$data->publicUser->getKey();
        }

        if ($data->ipAddress !== null && $data->ipAddress !== '') {
            $keys[] = 'support:tickets:ip:'.hash('sha256', $data->ipAddress);
        }

        $email = $this->normalizedContactEmail($data->contactEmail);

        if ($email !== null) {
            $keys[] = 'support:tickets:email:'.hash('sha256', $email);
        }

        return array_values(array_unique($keys));
    }

    private function normalizedContactEmail(?string $contactEmail): ?string
    {
        if ($contactEmail === null) {
            return null;
        }

        $normalized = strtolower(trim($contactEmail));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @return list<string>
     */
    private function publicReplyKeysFor(User $publicUser): array
    {
        $keys = [
            'support:replies:user:'.$publicUser->getKey(),
        ];

        return array_values(array_unique($keys));
    }

    /**
     * @return list<string>
     */
    private function guestReplyKeysFor(SupportTicket $ticket): array
    {
        $keys = [
            'support:replies:guest-ticket:'.$ticket->getKey(),
        ];

        if (is_string($ticket->contact_email_hash) &&
            $ticket->contact_email_hash !== ''
        ) {
            $keys[] = 'support:replies:guest-email:'.$ticket->contact_email_hash;
        }

        return array_values(array_unique($keys));
    }
}
