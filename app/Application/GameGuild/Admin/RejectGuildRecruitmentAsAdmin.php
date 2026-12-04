<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Admin;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class RejectGuildRecruitmentAsAdmin
{
    public function __construct(
        private GuildConfiguration $configuration,
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
    ) {}

    /**
     * Reject locally without pretending to change engine membership or bypassing blocked admission.
     *
     * @throws AuthorizationException If either admin view or recruitment-moderation permission is missing.
     * @throws ValidationException If the required audit reason is invalid.
     * @throws GuildActionRejectedException If the request is no longer actionable.
     * @throws QueryException If the rejection and audit cannot be committed together.
     * @throws ModelNotFoundException If the guild or request disappears or belongs to another source.
     * @throws PDOException If the rejection transaction cannot begin, commit or roll back.
     * @throws Throwable If a rejection transaction lifecycle listener propagates another failure.
     */
    public function reject(AdminUser $actor, GuildRecruitmentRequest $request, string $reason): void
    {
        if (! $this->permissions->can($actor, AdminPermissionKey::GameGuildsView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsRecruitmentManage)) {
            throw new AuthorizationException;
        }
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']])->validate();
        $this->database->connection('app')->transaction(function () use ($actor, $request, $reason): void {
            $current = GuildRecruitmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $guild = GameGuild::query()->where($this->configuration->scope())->findOrFail($current->guild_id);
            if (! in_array($current->state, ['pending', 'officer_review'], true)) {
                throw new GuildActionRejectedException('This recruitment request is no longer pending.');
            }
            $before = $current->only(['state', 'decided_at']);
            $current->update(['state' => 'rejected', 'active_key' => null, 'decided_at' => now()]);
            GuildOperation::query()->create([...$this->configuration->scope(),
                'operation_key' => (string) Str::ulid(), 'guild_id' => $guild->id, 'admin_id' => $actor->id,
                'action' => 'admin_recruitment_reject', 'state' => 'confirmed', 'reason' => $reason,
                'payload' => ['request_id' => $current->id, 'before' => $before,
                    'after' => $current->only(['state', 'decided_at'])]]);
        });
    }
}
