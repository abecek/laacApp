<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanRecord;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class FinalizeGameBan
{
    public function __construct(
        private DatabaseManager $database,
        private GameBanConfiguration $configuration,
        private GameBanTargets $targets,
        private GameBanProjection $projection,
        private RecordGameBanNotification $notifications,
    ) {}

    /**
     * Publish a confirmed engine result without overriding a newer portal decision.
     *
     * @throws PDOException|QueryException|Throwable When the local transaction cannot complete.
     */
    public function finish(GameAccountBanOperation $operation, ?GameBanRecord $ban): bool
    {
        return $this->database->connection('app')->transaction(function () use ($operation, $ban): bool {
            $operation = GameAccountBanOperation::query()->lockForUpdate()->find($operation->id);
            // A missing durable intent must never authorize a status change after a source write.
            if ($operation === null) {
                return false;
            }
            if ($operation->state !== 'pending') {
                return $operation->state === 'completed';
            }
            if ($ban?->fingerprint() !== $operation->after_fingerprint) {
                $operation->update(['state' => 'review']);

                return false;
            }
            $user = User::query()->lockForUpdate()->find($operation->user_id);
            if (! $this->matchesOperation($user, $operation) || $user === null) {
                $operation->update(['state' => 'review']);

                return false;
            }

            if (! $this->publishStatus($user, $operation, $ban)) {
                $operation->update(['state' => 'review']);

                return false;
            }

            $this->projection->apply($operation->external_account_id, $ban);
            $operation->update([
                'state' => 'completed',
                'banned_at' => $ban?->bannedAt,
            ]);

            return true;
        });
    }

    /**
     * Release only a portal block we still own, after a successful authoritative source check.
     *
     * @throws PDOException|QueryException|Throwable If the local status cannot be restored.
     */
    public function release(GameAccountBanControl $control): void
    {
        $this->database->connection('app')->transaction(function () use ($control): void {
            $current = GameAccountBanControl::query()->lockForUpdate()->find($control->id);
            if ($current === null || $current->source_fingerprint !== $control->source_fingerprint) {
                return;
            }
            $control = $current;
            $user = User::query()->lockForUpdate()->find($control->user_id);
            if ($user !== null && $user->status === PublicUserStatus::Banned
                && $user->auth_session_version === $control->session_version
                && $this->targets->stillMatches(
                    $user, $control->link_id, $control->external_account_id, $control->identity_fingerprint,
                )) {
                $this->notifications->removed($user, $control);
                $this->restore($user, $control);
            }
        });
    }

    /** @throws QueryException If the owned status transition cannot be published. */
    private function publishStatus(User $user, GameAccountBanOperation $operation, ?GameBanRecord $ban): bool
    {
        $active = $ban !== null && $ban->isActiveAt(now()->timestamp);
        if ($operation->action === GameBanAction::Impose) {
            if ($active) {
                $this->impose($user, $operation, $ban);
            }

            return true;
        }
        $control = $this->targets->control($operation->external_account_id);
        if ($control === null || $control->user_id !== $user->id
            || $control->source_fingerprint !== $operation->before_fingerprint) {
            return false;
        }
        if (! $active) {
            if ($operation->action === GameBanAction::Lift) {
                $this->notifications->lifted($user, $control, $operation->admin_display_name);
            }
            $this->restore($user, $control);

            return true;
        }
        $this->notifications->shortened($user, $control, $ban->expiresAt, $operation->admin_display_name);
        $control->update([
            'source_fingerprint' => $ban->fingerprint(), 'expires_at' => $ban->expiresAt, 'observed_at' => now('UTC'),
        ]);
        $this->notifications->imposed($user, $control);

        return true;
    }

    /** @throws QueryException If the local link cannot be read. */
    private function matchesOperation(?User $user, GameAccountBanOperation $operation): bool
    {
        $expected = $operation->action === GameBanAction::Impose
            ? $operation->previous_status : PublicUserStatus::Banned;

        return $user !== null && $user->status === $expected
            && $user->auth_session_version === $operation->session_version
            && $this->targets->stillMatches(
                $user, $operation->link_id, $operation->external_account_id, $operation->identity_fingerprint,
            );
    }

    /** @throws QueryException If the portal block cannot be recorded. */
    private function impose(User $user, GameAccountBanOperation $operation, GameBanRecord $ban): void
    {
        $version = $user->auth_session_version + 1;
        $user->forceFill(['status' => PublicUserStatus::Banned, 'auth_session_version' => $version])->save();
        $control = GameAccountBanControl::query()->create($this->configuration->scope() + [
            'external_account_id' => $operation->external_account_id, 'user_id' => $user->id,
            'link_id' => $operation->link_id, 'previous_status' => $operation->previous_status,
            'session_version' => $version, 'identity_fingerprint' => $operation->identity_fingerprint,
            'source_fingerprint' => $operation->after_fingerprint,
            'origin' => 'laac', 'ban_reason' => $ban->reason, 'banned_at' => $ban->bannedAt,
            'imposition_operation_id' => $operation->id,
            'expires_at' => $ban->expiresAt, 'moderator_name' => $operation->admin_display_name,
            'observed_at' => now('UTC'),
        ]);
        $this->notifications->imposed($user, $control);
    }

    /**
     * Restore the prior restriction, accounting for mailbox confirmation completed during the ban.
     *
     * @throws QueryException If the previous portal state cannot be restored.
     */
    private function restore(User $user, GameAccountBanControl $control): void
    {
        $status = $control->previous_status;
        if ($status === PublicUserStatus::PendingEmailVerification && $user->email_verified_at !== null) {
            $status = PublicUserStatus::Active;
        }
        $user->forceFill(['status' => $status])->save();
        $control->delete();
    }
}
