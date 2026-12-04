<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

final readonly class VerifyGuildLifecycleAuthority
{
    public function __construct(private GuildActorAccess $access, private AdminPermissionChecker $permissions) {}

    /**
     * Recheck current portal ownership/permission when delayed consent is dispatched, not only when scheduled.
     * System succession is authorized separately against the exact current source ban in the SQL handler.
     *
     * @throws AuthorizationException If the original owner/admin no longer has current authority.
     * @throws QueryException If current identities/permissions cannot be read.
     */
    public function check(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): void
    {
        if ($intent->mode === 'system') {
            return;
        }
        if ($intent->mode === 'admin') {
            $admin = AdminUser::query()->find($intent->admin_id);
            $permission = $intent->action === 'dissolve' ? AdminPermissionKey::GameGuildsDelete
                : AdminPermissionKey::GameGuildsLeadershipManage;
            if (! $this->permissions->can($admin, $permission)) {
                throw new AuthorizationException;
            }

            return;
        }
        $user = User::query()->find($intent->user_id);
        if ($user === null || ! $this->access->characters($user)->contains('external_character_id', $source->owner)) {
            throw new AuthorizationException;
        }
    }
}
