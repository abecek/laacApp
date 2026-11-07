<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameBan\Data\AccountGameBanData;
use App\Domain\Auth\PublicUserStatus;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\User;
use Illuminate\Database\QueryException;

final readonly class ReadAccountGameBan
{
    public function __construct(private GameBanConfiguration $configuration, private GameBanTargets $targets) {}

    /**
     * Permit password/MFA-authenticated ban inspection, never normal account actions or a different identity's data.
     *
     * @throws QueryException If the owner's local ban association cannot be read.
     */
    public function allowsRestrictedLogin(User $user): bool
    {
        return $this->control($user) !== null;
    }

    /**
     * Retain the last confirmed reason while an outage delays expiration checks; no runtime TFS reads.
     *
     * @throws QueryException If the owner's local ban details cannot be read.
     */
    public function forUser(User $user): ?AccountGameBanData
    {
        $control = $this->control($user);
        if ($control === null) {
            return null;
        }

        return new AccountGameBanData(
            $control->ban_reason, $control->moderator_name,
            $control->banned_at === null ? null : gmdate('Y-m-d H:i:s', $control->banned_at).' UTC',
            $control->expires_at === null || $control->expires_at === 0 ? null
                : gmdate('Y-m-d H:i:s', $control->expires_at).' UTC',
            $control->expires_at === 0,
            $this->verificationOverdue($control),
            $control->observed_at === null ? null : $control->observed_at->format('Y-m-d H:i:s').' UTC',
        );
    }

    /** An old or expired observation remains explanatory, never authorization to unblock the account. */
    private function verificationOverdue(GameAccountBanControl $control): bool
    {
        return $control->observed_at === null || $control->observed_at->timestamp
            < now()->timestamp - $this->configuration->staleAfterSeconds()
            || ($control->expires_at !== null && $control->expires_at !== 0
                && $control->expires_at < now()->timestamp);
    }

    /** @throws QueryException If the current verified ownership boundary cannot be read. */
    private function control(User $user): ?GameAccountBanControl
    {
        if ($user->status !== PublicUserStatus::Banned) {
            return null;
        }
        $control = GameAccountBanControl::query()->where($this->configuration->scope())
            ->where('user_id', $user->id)->first();

        return $control !== null && $this->targets->stillMatches(
            $user, $control->link_id, $control->external_account_id, $control->identity_fingerprint,
        ) ? $control : null;
    }
}
