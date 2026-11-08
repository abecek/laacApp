<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBan\GameAccountBan;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class MirrorExternalGameBans
{
    public function __construct(
        private DatabaseManager $database,
        private GameBanConfiguration $configuration,
        private GameBanTargets $targets,
        private RecordGameBanNotification $notifications,
    ) {}

    /**
     * Respect authoritative bans without writing to TFS or confusing an existing independent portal block.
     * Call after snapshot publication, while holding the account_bans dataset lock.
     *
     * @throws GameBanSourceFailureException If source identity/current state cannot be verified.
     * @throws PDOException|QueryException If local ownership cannot be committed.
     */
    public function synchronize(GameBanSourceInterface $source): void
    {
        $scope = $this->configuration->scope();
        foreach (GameAccountBan::query()->where($scope)->orderBy('id')->cursor() as $observation) {
            $link = UserGameAccountLink::query()->where($scope)
                ->where('external_account_id', $observation->external_account_id)
                ->where('status', GameAccountLinkStatus::Active)->first();
            if ($link === null || $this->hasPending($observation->external_account_id)) {
                continue;
            }
            $identity = $source->readBanIdentity($observation->external_account_id);
            $ban = $source->readAccountBan($observation->external_account_id);
            if ($identity === null || $ban === null || ! $ban->isActiveAt(now()->timestamp)
                || $ban->fingerprint() !== $observation->source_fingerprint) {
                continue;
            }
            $this->publish($link, $identity, $ban);
        }
    }

    /** @throws QueryException If unfinished local intents cannot be read. */
    private function hasPending(string $accountId): bool
    {
        return GameAccountBanOperation::query()->where($this->configuration->scope())
            ->where('external_account_id', $accountId)->where('state', 'pending')->exists();
    }

    /** @throws PDOException|QueryException If the local ban mirror cannot be committed. */
    private function publish(UserGameAccountLink $link, GameBanIdentity $identity, GameBanRecord $ban): void
    {
        $this->database->connection('app')->transaction(function () use ($link, $identity, $ban): void {
            $user = User::query()->lockForUpdate()->find($link->user_id);
            if ($user === null || $user->status === PublicUserStatus::Deleted
                || ! $this->targets->stillMatches($user, $link->id, $identity->accountId, $identity->fingerprint())
                || $this->hasPending($identity->accountId)) {
                return;
            }
            $control = $this->targets->control($identity->accountId);
            if ($control !== null) {
                $this->refreshOwned($user, $control, $ban);

                return;
            }
            $previous = $user->status;
            $version = $user->auth_session_version + 1;
            $user->forceFill(['status' => PublicUserStatus::Banned, 'auth_session_version' => $version])->save();
            $control = GameAccountBanControl::query()->create($this->configuration->scope() + $this->details($ban) + [
                'external_account_id' => $identity->accountId, 'user_id' => $user->id, 'link_id' => $link->id,
                'previous_status' => $previous, 'session_version' => $version,
                'identity_fingerprint' => $identity->fingerprint(), 'origin' => 'external',
            ]);
            $this->notifications->imposed($user, $control);
        });
    }

    /** @throws QueryException If a still-owned ban observation cannot be refreshed. */
    private function refreshOwned(User $user, GameAccountBanControl $control, GameBanRecord $ban): void
    {
        if ($control->user_id !== $user->id || $user->status !== PublicUserStatus::Banned
            || $control->session_version !== $user->auth_session_version
            || ! $this->targets->stillMatches(
                $user, $control->link_id, $control->external_account_id, $control->identity_fingerprint,
            )) {
            return;
        }
        $details = $this->details($ban);
        if ($control->source_fingerprint === $ban->fingerprint()) {
            if ($control->origin === 'laac') {
                $details['moderator_name'] = $control->moderator_name ?? $ban->moderatorName;
            }
            $control->update($details);
            $this->notifications->imposed($user, $control);

            return;
        }
        if ($control->banned_at === $ban->bannedAt) {
            // TFS does not identify who edited an existing ban; do not attribute this to its original issuer.
            $this->notifications->shortened($user, $control, $ban->expiresAt);
        }
        $control->update($details + ['origin' => 'external', 'imposition_operation_id' => null]);
        $this->notifications->imposed($user, $control);
    }

    /** @return array<string, int|string|null> */
    private function details(GameBanRecord $ban): array
    {
        return [
            'source_fingerprint' => $ban->fingerprint(), 'ban_reason' => $ban->reason,
            'banned_at' => $ban->bannedAt, 'expires_at' => $ban->expiresAt,
            'moderator_name' => $ban->moderatorName, 'observed_at' => now('UTC')->format('Y-m-d H:i:s'),
        ];
    }
}
