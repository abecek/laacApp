<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class AuthorizeGuildLifecycle
{
    public function __construct(
        private GuildActorAccess $access,
        private Hasher $hasher,
        private PublicTwoFactorAuthenticator $twoFactor,
        private InspectGuildLifecycle $source,
        private AdminPermissionChecker $permissions,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * Require fresh password/MFA and current source ownership, not a stale portal guild role.
     *
     * @throws AuthorizationException If active verified ownership is absent.
     * @throws ValidationException If current credentials are invalid.
     * @throws QueryException If current identity/source data cannot be read.
     * @throws Throwable If source resolution or MFA extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GuildActionRejectedException If current source or lifecycle prerequisites reject the operation.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws DecryptException If the stored MFA secret cannot be decrypted.
     * @throws InvalidCharactersException If a stored MFA secret contains invalid characters.
     * @throws SecretKeyTooShortException If the stored MFA secret is too short.
     * @throws IncompatibleWithGoogleAuthenticatorException If the stored MFA secret is incompatible.
     */
    public function owner(User $user, GameGuild $guild, #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code): GuildLifecycleSnapshotData
    {
        $this->access->user($user);
        if (! $this->configuration->enabled('management_enabled')) {
            throw new AuthorizationException;
        }
        if (! $this->hasher->check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        if ($user->hasPublicTwoFactorAuthentication() && ! $this->twoFactor->verifyCode($user, $code)) {
            throw ValidationException::withMessages(['code' => __('Enter a valid, unused two-factor code.')]);
        }
        $source = $this->source->read($guild);
        $owned = $this->access->characters($user)->pluck('external_character_id')->all();
        if ($source === null || $source->owner !== $guild->leader_id || ! in_array($source->owner, $owned, true)
            || ! ($source->member($source->owner)['eligible'] ?? false)) {
            throw new AuthorizationException;
        }

        return $source;
    }

    /**
     * Administrator intervention may choose any eligible member, but requires a dedicated permission and reason.
     *
     * @throws AuthorizationException If the administrator lacks current permission.
     * @throws ValidationException If action/reason is invalid.
     * @throws GuildActionRejectedException If source identity no longer matches the guild.
     * @throws QueryException If source or permission data cannot be read.
     * @throws Throwable If source resolution or snapshot extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     */
    public function administrator(AdminUser $admin, GameGuild $guild, string $action,
        string $reason): GuildLifecycleSnapshotData
    {
        Validator::make(['action' => $action, 'reason' => $reason], [
            'action' => ['required', 'in:transfer,dissolve'], 'reason' => ['required', 'string', 'max:1000'],
        ])->validate();
        $permission = $action === 'transfer' ? AdminPermissionKey::GameGuildsLeadershipManage
            : AdminPermissionKey::GameGuildsDelete;
        if (! $this->permissions->can($admin->fresh(), $permission)) {
            throw new AuthorizationException;
        }
        $snapshot = $this->source->read($guild);
        if ($snapshot === null || $snapshot->owner !== $guild->leader_id) {
            throw new GuildActionRejectedException('The guild identity or leadership changed.');
        }

        return $snapshot;
    }

    /**
     * Validate action prerequisites separately from actor authentication; TFS rechecks source authority.
     *
     * @throws GuildActionRejectedException If the destination or war state rejects the requested action.
     */
    public function target(GuildLifecycleSnapshotData $source, string $action, ?string $target, string $mode): void
    {
        if ($action === 'dissolve') {
            $this->assertDissolutionWarState($source);

            return;
        }
        $candidate = $target === null ? null : $source->member($target);
        if ($candidate === null || ! $candidate['eligible'] || $target === $source->owner
            || ($mode !== 'admin' && $candidate['role'] !== 2)) {
            throw new GuildActionRejectedException('Select an eligible vice-leader.');
        }
    }

    /**
     * Cancel only as a current verified owner or a currently authorized admin with an audit reason.
     *
     * @throws AuthorizationException If current owner/admin authority is absent.
     * @throws ValidationException If the admin reason is missing.
     * @throws QueryException If source/permission state cannot be read.
     * @throws Throwable If source snapshot/resolution extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GuildActionRejectedException If current source or lifecycle prerequisites reject the operation.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     */
    public function cancellation(User|AdminUser $actor, GameGuild $guild, string $reason): void
    {
        if ($actor instanceof AdminUser) {
            if (! $this->permissions->can($actor->fresh(), AdminPermissionKey::GameGuildsDelete)) {
                throw new AuthorizationException;
            }
            Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']])->validate();

            return;
        }
        if (! $this->configuration->enabled('management_enabled')) {
            throw new AuthorizationException;
        }
        $snapshot = $this->source->read($guild);
        if ($snapshot === null || ! $this->access->characters($actor)
            ->contains('external_character_id', $snapshot->owner)) {
            throw new AuthorizationException;
        }
    }

    /** @throws GuildActionRejectedException If the offline-only legacy protocol cannot end active wars. */
    private function assertDissolutionWarState(GuildLifecycleSnapshotData $source): void
    {
        if ($source->activeWar && ! $this->configuration->enabled('runtime_enabled')) {
            throw new GuildActionRejectedException('An active guild war prevents dissolution.');
        }
    }
}
