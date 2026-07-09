<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\CreateSupportTicketData;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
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
    public function ensurePublicReplyIsAllowed(User $publicUser, ?string $ipAddress): void
    {
        $maximumAttempts = $this->supportConfig->ticketRateLimitMaxAttempts();

        foreach ($this->publicReplyKeysFor($publicUser, $ipAddress) as $key) {
            if (RateLimiter::tooManyAttempts($key, $maximumAttempts)) {
                throw new SupportTicketRateLimitExceededException('Please wait before sending another support reply.');
            }
        }
    }

    /**
     * Count a successful public reply against the support rate-limit identities.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function hitPublicReply(User $publicUser, ?string $ipAddress): void
    {
        $decaySeconds = $this->supportConfig->ticketRateLimitDecaySeconds();

        foreach ($this->publicReplyKeysFor($publicUser, $ipAddress) as $key) {
            RateLimiter::hit($key, $decaySeconds);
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
    private function publicReplyKeysFor(User $publicUser, ?string $ipAddress): array
    {
        $keys = [
            'support:replies:user:'.$publicUser->getKey(),
        ];

        if ($ipAddress !== null && $ipAddress !== '') {
            $keys[] = 'support:replies:ip:'.hash('sha256', $ipAddress);
        }

        return array_values(array_unique($keys));
    }
}
