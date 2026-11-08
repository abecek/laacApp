<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanPendingException;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\AdminUser;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ManageGameAccountBan
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameBanConfiguration $configuration,
        private ResolveGameBanSource $source,
        private GameSyncLock $locks,
        private GameBanTargets $targets,
        private FinalizeGameBan $finalize,
        private DatabaseManager $database,
    ) {}

    /**
     * Persist the intent before touching TFS; only a confirmed engine result may change the portal state.
     *
     * @throws GameBanConflictException When authorization, validation, or the current source state rejects the request.
     * @throws GameBanPendingException When the write or local finalization outcome requires verification.
     * @throws GameDriverOperationException If the configured game driver cannot be resolved.
     * @throws PDOException If state cannot be inspected before writing.
     * @throws QueryException If local state or the durable intent cannot be persisted.
     * @throws GameBanSourceFailureException If authoritative state cannot be read before writing.
     */
    public function execute(
        AdminUser $actor,
        User $target,
        GameBanAction $action,
        string $reason,
        ?int $expiresAt = null,
        ?string $expectedFingerprint = null,
    ): void {
        $this->authorize($actor, $action);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new GameBanConflictException('Enter a reason between 1 and 255 characters.');
        }
        $lock = $this->locks->acquire(GameSyncDataset::AccountBans);
        if ($lock === null) {
            throw new GameBanConflictException(
                'Another account ban operation is in progress. Try again after it completes.');
        }

        try {
            $driver = $this->source->resolve();
            $link = $this->targets->link($target);
            if ($link === null || $link->external_account_id === null) {
                throw new GameBanConflictException('An active compatible game account link is required.');
            }
            $identity = $this->targets->identity($target, $link->external_account_id);
            $before = $driver->readAccountBan($identity->accountId);
            if ($before?->fingerprint() !== $expectedFingerprint) {
                throw new GameBanConflictException(
                    'The game ban changed or an expired row exists. Refresh before retrying.');
            }
            $after = $this->desiredBan($action, $identity, $reason, $before, $expiresAt);
            $operation = $this->prepare($actor, $target, $link->id, $identity, $action, $reason, $before, $after);

            $this->writeAndFinalize($driver, $operation, $identity, $before, $after);
        } finally {
            $lock->release();
        }
    }

    /** @throws GameBanConflictException If the actor cannot execute the requested game write. */
    private function authorize(AdminUser $actor, GameBanAction $action): void
    {
        $permission = $action === GameBanAction::Impose ? AdminPermissionKey::GameBansImpose
            : AdminPermissionKey::GameBansManage;
        if (! $this->permissions->can($actor, $permission) || ! $this->configuration->writesEnabled()) {
            throw new GameBanConflictException('Game ban writes are unavailable or not permitted.');
        }
    }

    /**
     * @throws GameBanConflictException If the engine explicitly rejects the transaction.
     * @throws GameBanPendingException If either commit result cannot be confirmed.
     * @throws PDOException If recording a known rejection fails.
     */
    private function writeAndFinalize(
        GameBanSourceInterface $driver,
        GameAccountBanOperation $operation,
        GameBanIdentity $identity,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): void {
        try {
            $driver->writeAccountBan($identity, $before, $after);
        } catch (GameBanConflictException $exception) {
            $operation->update(['state' => 'failed']);

            throw $exception;
        } catch (Throwable) {
            throw $this->pending();
        }
        try {
            $finished = $this->finalize->finish($operation, $after);
        } catch (Throwable) {
            throw $this->pending();
        }
        if (! $finished) {
            throw $this->pending();
        }
    }

    /**
     * Never extend a ban, replace an expired source row, or overwrite the original reason on shortening.
     *
     * @throws GameBanConflictException When the requested transition or expiry is invalid.
     */
    private function desiredBan(
        GameBanAction $action,
        GameBanIdentity $identity,
        string $reason,
        ?GameBanRecord $before,
        ?int $expiresAt,
    ): ?GameBanRecord {
        $now = now()->timestamp;
        if ($action === GameBanAction::Impose) {
            return $this->newBan($identity, $reason, $before, $expiresAt);
        }

        if ($before === null || ! $before->isActiveAt($now)) {
            throw new GameBanConflictException('Only an active game ban can be shortened or lifted.');
        }
        if ($action === GameBanAction::Lift) {
            return null;
        }
        if ($expiresAt === null || $expiresAt <= $now
            || ($before->expiresAt !== 0 && $expiresAt >= $before->expiresAt)) {
            throw new GameBanConflictException(
                'The new expiry must be in the future and earlier than the current expiry.');
        }

        return new GameBanRecord(
            $before->accountId, $before->reason, $before->bannedAt, $expiresAt, $before->moderatorId,
        );
    }

    /** @throws GameBanConflictException If an existing row prevents insertion or the expiry is invalid. */
    private function newBan(
        GameBanIdentity $identity,
        string $reason,
        ?GameBanRecord $before,
        ?int $expiresAt,
    ): GameBanRecord {
        $moderator = $this->configuration->moderatorId();
        if ($before !== null || $moderator === null || $expiresAt === null
            || ($expiresAt !== 0 && $expiresAt <= now()->timestamp)) {
            throw new GameBanConflictException('A new ban requires no existing row and a future or permanent expiry.');
        }

        return new GameBanRecord($identity->accountId, $reason, now()->timestamp, $expiresAt, $moderator);
    }

    /**
     * Lock the target and record the exact before/after fingerprints with the moderator's audit reason.
     *
     * @throws GameBanConflictException When the local state no longer permits the requested ban change.
     * @throws PDOException If the durable intent cannot be committed.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    private function prepare(
        AdminUser $actor,
        User $target,
        int $linkId,
        GameBanIdentity $identity,
        GameBanAction $action,
        string $reason,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): GameAccountBanOperation {
        return $this->database->connection('app')->transaction(function () use (
            $actor, $target, $linkId, $identity, $action, $reason, $before, $after,
        ): GameAccountBanOperation {
            $user = User::query()->lockForUpdate()->find($target->id);
            if ($user === null || ! $this->targets->stillMatches(
                $user, $linkId, $identity->accountId, $identity->fingerprint(),
            )) {
                throw new GameBanConflictException('The local account or link changed. Refresh before retrying.');
            }
            $scope = $this->configuration->scope();
            if (GameAccountBanOperation::query()->where($scope)->where('external_account_id', $identity->accountId)
                ->where('state', 'pending')->exists()) {
                throw new GameBanConflictException('A previous ban operation still requires verification.');
            }

            $this->assertLocalTransition($user, $action, $identity, $before);

            return GameAccountBanOperation::query()->create($scope + [
                'external_account_id' => $identity->accountId, 'user_id' => $user->id,
                'link_id' => $linkId, 'admin_user_id' => $actor->id, 'action' => $action, 'state' => 'pending',
                'admin_display_name' => $actor->nickname,
                'change_reason' => $reason, 'before_fingerprint' => $before?->fingerprint(),
                'after_fingerprint' => $after?->fingerprint(), 'identity_fingerprint' => $identity->fingerprint(),
                'before_expires_at' => $before?->expiresAt, 'after_expires_at' => $after?->expiresAt,
                'previous_status' => $user->status, 'session_version' => $user->auth_session_version,
            ]);
        });
    }

    /** @throws GameBanConflictException If the portal status or ban ownership cannot safely be changed. */
    private function assertLocalTransition(
        User $user,
        GameBanAction $action,
        GameBanIdentity $identity,
        ?GameBanRecord $before,
    ): void {
        $control = $this->targets->control($identity->accountId);
        if ($action === GameBanAction::Impose) {
            if ($control !== null
                || in_array($user->status, [PublicUserStatus::Banned, PublicUserStatus::Deleted], true)) {
                throw new GameBanConflictException('This portal account cannot receive a new managed ban.');
            }

            return;
        }

        if ($control === null || ! $this->ownsControl($user, $control, $identity, $before)) {
            throw new GameBanConflictException('Only an unchanged, LAAC-managed ban can be edited here.');
        }
    }

    /** Match the full ownership token; a newer local or source decision must never be overwritten. */
    private function ownsControl(
        User $user,
        GameAccountBanControl $control,
        GameBanIdentity $identity,
        ?GameBanRecord $before,
    ): bool {
        return $control->origin === 'laac' && $control->user_id === $user->id
            && $user->status === PublicUserStatus::Banned
            && $control->session_version === $user->auth_session_version
            && $control->identity_fingerprint === $identity->fingerprint()
            && $control->source_fingerprint === $before?->fingerprint();
    }

    private function pending(): GameBanPendingException
    {
        return new GameBanPendingException(
            'The result requires verification. Wait for account ban sync before retrying.');
    }
}
