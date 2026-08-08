<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\CreatedGameAccountReconstructionToken;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\GameAccountReconstructionToken;
use Illuminate\Database\DatabaseManager;
use Throwable;

final readonly class CreateGameAccountReconstructionToken
{
    public function __construct(
        private GameAccountReconstructionConfiguration $configuration,
        private DatabaseManager $databaseManager,
    ) {}

    /**
     * Issue one reconstruction link, replacing any link that is still outstanding.
     *
     * Exactly one token may be usable per record, so a re-send invalidates the previous link rather than
     * leaving two live paths to the same identity. The raw value is returned for immediate delivery and
     * never stored.
     *
     * @throws Throwable
     */
    public function create(GameAccountReconstruction $record): CreatedGameAccountReconstructionToken
    {
        $rawToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addHours($this->configuration->tokenTtlHours());

        /** @var GameAccountReconstructionToken $token */
        $token = $this->databaseManager->connection('app')->transaction(
            function () use ($record, $rawToken, $expiresAt): GameAccountReconstructionToken {
                $this->revokeActiveTokens($record);

                return GameAccountReconstructionToken::query()->create([
                    'reconstruction_id' => $record->getKey(),
                    'token_hash' => $this->hashToken($rawToken),
                    'expires_at' => $expiresAt,
                    'used_at' => null,
                    'revoked_at' => null,
                ]);
            },
        );

        return new CreatedGameAccountReconstructionToken($token, $rawToken, $expiresAt);
    }

    /** Produce the deterministic lookup digest while keeping raw tokens out of storage and logs. */
    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Invalidate every currently usable link for the record.
     *
     * Import reuses this when a newly discovered address conflict makes an already-delivered link unsafe,
     * so revocation cannot live inside the issuing transaction alone.
     */
    public function revokeActiveTokens(GameAccountReconstruction $record): int
    {
        return GameAccountReconstructionToken::query()
            ->where('reconstruction_id', $record->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }
}
