<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PDOException;
use Throwable;

/**
 * Documented exception types count toward coupling without adding runtime collaborators.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class AdminManageGuildWar
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
        private ReadGuildWarAgreements $agreements,
        private GuildWarJournal $journal,
        private GuildWarStakeHandlerInterface $stakes,
    ) {}

    /**
     * Record an independently permission-checked administrator decision; game confirmation still owns the result.
     *
     * @throws AuthorizationException If the administrator lacks current war-management permission.
     * @throws ValidationException If reason or outcome is invalid.
     * @throws GuildActionRejectedException If an operation is pending or the war is not active.
     * @throws QueryException If permissions or local intent/audit persistence fail.
     * @throws ModelNotFoundException If the scoped agreement has disappeared.
     * @throws JsonEncodingException If intent/audit data cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If persistence or transaction/model lifecycle extensions fail.
     */
    public function end(AdminUser $actor, int $agreementId, string $outcome, string $reason): void
    {
        if (! $this->permissions->can($actor->fresh(), AdminPermissionKey::GameGuildWarsManage)) {
            throw new AuthorizationException;
        }
        Validator::make(compact('outcome', 'reason'), ['outcome' => 'required|in:one,two,draw,unresolved',
            'reason' => 'required|string|min:3|max:1000'])->validate();
        $this->database->connection('app')->transaction(function () use (
            $actor, $agreementId, $outcome, $reason
        ): void {
            $war = $this->agreements->query()->lockForUpdate()->findOrFail($agreementId);
            if ($war->state !== 'active' || $war->bridge_operation_id !== null) {
                throw new GuildActionRejectedException('This war action is not currently available.');
            }
            $war->update(['state' => 'end_pending', 'pending_result' => [
                'outcome' => $outcome, 'reason' => 'administrative', 'admin_id' => $actor->id,
            ]]);
            $this->journal->record($war, 'administrative_end_requested', adminId: $actor->id,
                data: ['outcome' => $outcome, 'reason' => $reason]);
        }, 3);
    }

    /**
     * Archive unissued/terminal agreements, or request source-confirmed termination before archiving active wars.
     *
     * @throws AuthorizationException If current war-management permission is absent.
     * @throws ValidationException If outcome or reason is invalid.
     * @throws GuildActionRejectedException If a command may already be executing or escrow release is unavailable.
     * @throws ModelNotFoundException If the scoped agreement disappeared.
     * @throws QueryException If intent, deletion or audit persistence fails.
     * @throws JsonEncodingException If audit data cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If model or transaction lifecycle extensions fail.
     */
    public function remove(AdminUser $actor, int $agreementId, string $outcome, string $reason): void
    {
        if (! $this->permissions->can($actor->fresh(), AdminPermissionKey::GameGuildWarsManage)) {
            throw new AuthorizationException;
        }
        Validator::make(compact('outcome', 'reason'), ['outcome' => 'required|in:one,two,draw,unresolved',
            'reason' => 'required|string|min:3|max:1000'])->validate();
        $this->database->connection('app')->transaction(function () use (
            $actor, $agreementId, $outcome, $reason
        ): void {
            $war = $this->agreements->query()->lockForUpdate()->findOrFail($agreementId);
            if ($war->bridge_operation_id !== null || in_array($war->state, ['start_pending', 'end_pending'], true)) {
                throw new GuildActionRejectedException('This war action is not currently available.');
            }
            $this->journal->record($war, 'removal_requested', adminId: $actor->id,
                data: ['reason' => $reason, 'outcome' => $outcome]);
            if ($war->state === 'active') {
                $war->update(['removal_requested_at' => now()]);
                $this->end($actor, $war->id, $outcome, $reason);

                return;
            }
            if ($war->active_pair !== null) {
                $this->stakes->release($this->journal->stakeContext($war, 'release'));
                $war->update(['state' => 'cancelled', 'active_pair' => null]);
            }
            $war->delete();
        }, 3);
    }
}
