<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\SupportGuestThreadAccessLinkData;
use App\Application\Support\Exceptions\InvalidSupportGuestThreadAccessException;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketGuestAccessToken;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class SupportGuestThreadAccessManager
{
    public function __construct(
        private readonly SupportConfiguration $supportConfig,
        private readonly Encrypter $encrypter,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * Reuse the current active guest-thread token when possible, otherwise issue a new one.
     *
     * @throws Throwable
     */
    public function issueForTicket(SupportTicket $ticket): SupportGuestThreadAccessLinkData
    {
        if ($ticket->public_user_id !== null ||
            ! is_string($ticket->contact_email) ||
            $ticket->contact_email === ''
        ) {
            throw ValidationException::withMessages([
                'ticket' => 'Guest thread access may only be issued for guest support tickets with a contact email.',
            ]);
        }

        return $this->issueTokenForTicket($ticket);
    }

    /**
     * Issue an external support link for account-security tickets reached from security emails.
     *
     * @throws Throwable
     */
    public function issueExternalAccessForTicket(SupportTicket $ticket): SupportGuestThreadAccessLinkData
    {
        if (! $ticket->category->allowsExternalGuestThreadAccess() ||
            $ticket->public_access_mode !== SupportTicketPublicAccessMode::ExternalSecurityReporter ||
            ! is_string($ticket->contact_email) ||
            $ticket->contact_email === ''
        ) {
            throw ValidationException::withMessages([
                'ticket' => 'External thread access may only be issued for supported account-security tickets.',
            ]);
        }

        return $this->issueTokenForTicket($ticket);
    }

    /**
     * Resolve an active guest-thread token for a concrete support ticket.
     *
     * @throws InvalidSupportGuestThreadAccessException
     */
    public function resolve(SupportTicket $ticket, string $rawToken): SupportTicketGuestAccessToken
    {
        /** @var SupportTicketGuestAccessToken|null $token */
        $token = SupportTicketGuestAccessToken::query()
            ->where('support_ticket_id', $ticket->getKey())
            ->where('token_hash', $this->hashToken($rawToken))
            ->first();

        if ($token === null || $token->revoked_at !== null || now()->greaterThanOrEqualTo($token->expires_at)) {
            throw new InvalidSupportGuestThreadAccessException;
        }

        return $token;
    }

    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    private function activeTokenForTicket(SupportTicket $ticket): ?SupportTicketGuestAccessToken
    {
        return SupportTicketGuestAccessToken::query()
            ->where('support_ticket_id', $ticket->getKey())
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->oldest('id')
            ->first();
    }

    /**
     * Reuse an active token or create a new encrypted guest-thread token.
     *
     * @throws Throwable
     */
    private function issueTokenForTicket(SupportTicket $ticket): SupportGuestThreadAccessLinkData
    {
        $activeToken = $this->activeTokenForTicket($ticket);

        if ($activeToken !== null) {
            return new SupportGuestThreadAccessLinkData(
                token: $activeToken,
                rawToken: $this->decryptRawToken($activeToken),
                expiresAt: Carbon::parse((string) $activeToken->getRawOriginal('expires_at')),
            );
        }

        $rawToken = bin2hex(random_bytes(32));
        /** @var Carbon $expiresAt */
        $expiresAt = now()->addMinutes($this->supportConfig->guestThreadAccessTokenTtlMinutes());

        /** @var SupportTicketGuestAccessToken $token */
        $token = $this->database->connection('app')->transaction(
            function () use ($ticket, $rawToken, $expiresAt): SupportTicketGuestAccessToken {
                return SupportTicketGuestAccessToken::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'token_hash' => $this->hashToken($rawToken),
                    'token_ciphertext' => $this->encrypter->encryptString($rawToken),
                    'expires_at' => $expiresAt,
                    'used_at' => null,
                    'revoked_at' => null,
                ]);
            }
        );

        return new SupportGuestThreadAccessLinkData(
            token: $token,
            rawToken: $rawToken,
            expiresAt: $expiresAt,
        );
    }

    private function decryptRawToken(SupportTicketGuestAccessToken $token): string
    {
        try {
            return $this->encrypter->decryptString($token->getRawOriginal('token_ciphertext'));
        } catch (DecryptException $exception) {
            $token->forceFill(['revoked_at' => now()])->save();

            throw $exception;
        }
    }
}
