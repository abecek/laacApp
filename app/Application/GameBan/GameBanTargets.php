<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\GameBanIdentity;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\User;
use Illuminate\Database\QueryException;

final readonly class GameBanTargets
{
    public function __construct(private GameBanConfiguration $configuration) {}

    /** @throws QueryException When the local link cannot be read. */
    public function link(User $user): ?UserGameAccountLink
    {
        $link = $user->gameAccountLinks()->where($this->configuration->scope())
            ->where('status', GameAccountLinkStatus::Active)->first();

        return $link !== null && $link->external_account_id !== null && trim($link->external_account_id) !== ''
            ? $link : null;
    }

    /** @throws QueryException When the managed ban association cannot be read. */
    public function control(string $accountId): ?GameAccountBanControl
    {
        return GameAccountBanControl::query()->where($this->configuration->scope())
            ->where('external_account_id', $accountId)->first();
    }

    /** Bind the expected source identity to the existing verified local link. */
    public function identity(User $user, string $accountId): GameBanIdentity
    {
        return new GameBanIdentity($accountId, $user->nickname, $user->email);
    }

    /**
     * Recheck the local ownership boundary before completing or undoing a ban.
     *
     * @throws QueryException When the local link cannot be read.
     */
    public function stillMatches(User $user, int $linkId, string $accountId, string $fingerprint): bool
    {
        $link = $this->link($user);

        return $link?->id === $linkId && $link->external_account_id === $accountId
            && $this->identity($user, $accountId)->fingerprint() === $fingerprint;
    }
}
