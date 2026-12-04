<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Settings;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Access\GuildBurstLimiter;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ManageGuildSettings
{
    public function __construct(
        private VerifyGuildOfficer $officers,
        private GuildConfiguration $configuration,
        private DatabaseManager $database,
        private AdminPermissionChecker $permissions,
        private GuildActionLimiter $limiter,
        private GuildDescriptionValidator $descriptions,
        private RecordGuildActivity $activity,
        private GuildActorAccess $access,
        private GuildBurstLimiter $bursts,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException If current source leadership does not authorize settings changes.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     * @throws ValidationException If local presentation/recruitment input is invalid.
     * @throws QueryException If source verification or the audited settings transaction fails.
     * @throws JsonEncodingException If the settings audit cannot be serialized by Eloquent.
     * @throws HttpException If source scope or guild lifecycle changes before persistence.
     * @throws ModelNotFoundException If the guild row disappears before its lock is acquired.
     * @throws InvalidArgumentException If the configured allowance or description limits are malformed.
     * @throws PDOException If the settings transaction cannot begin, commit or roll back.
     * @throws Throwable If a settings transaction lifecycle listener propagates another failure.
     */
    public function update(User $actor, GameGuild $guild, array $input, ?int $characterId = null): void
    {
        $this->limiter->management($actor);
        if ($this->officers->role($actor, $guild) !== 'leader') {
            throw new AuthorizationException;
        }
        $choices = $this->actors($actor, $guild);
        $selected = $characterId === null && $choices->count() === 1 ? $choices->first()
            : $choices->firstWhere('id', $characterId);
        if ($selected === null) {
            throw new AuthorizationException;
        }
        $this->bursts->hit('guild', $guild->id);
        $this->persist($guild, $this->validated($input), $actor->id, null, null, $selected->name);
    }

    /**
     * Expose individually authorized identities; an account's other members do not inherit its leader's role.
     *
     * @return Collection<int, GameCharacter>
     *
     * @throws AuthorizationException If the account/source no longer authorizes management.
     * @throws QueryException If source roles or owned identities cannot be read.
     * @throws GameDriverOperationException If the active profile cannot initialize.
     */
    public function actors(User $actor, GameGuild $guild): Collection
    {
        $roles = $this->officers->characterRoles($actor, $guild);

        return $this->access->characters($actor)->filter(static function (GameCharacter $character) use ($roles): bool {
            return ($roles[$character->external_character_id] ?? '') === 'leader';
        });
    }

    /**
     * Keep moderation independent of public module enablement; never grant TFS write access implicitly.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException If the admin lacks guild view/update permission.
     * @throws ValidationException If the edit or mandatory audit reason is invalid.
     * @throws InvalidArgumentException If configured description limits exceed storage bounds.
     * @throws QueryException If the audited local edit fails.
     * @throws JsonEncodingException If the settings audit cannot be serialized by Eloquent.
     * @throws HttpException If current guild scope/lifecycle no longer allows editing.
     * @throws ModelNotFoundException If the guild row disappears before its lock is acquired.
     * @throws PDOException If the settings transaction cannot begin, commit or roll back.
     * @throws Throwable If a settings transaction lifecycle listener propagates another failure.
     */
    public function updateAsAdmin(AdminUser $actor, GameGuild $guild, array $input, string $reason): void
    {
        if (! $this->permissions->can($actor, AdminPermissionKey::GameGuildsView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsManage)) {
            throw new AuthorizationException;
        }
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']])->validate();
        $this->bursts->hit('admin', $actor->id);
        $this->persist($guild, $this->validated($input), null, $actor->id, $reason, 'Administration');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException If any presentation/recruitment rule is violated.
     * @throws InvalidArgumentException If configured description limits exceed storage bounds.
     */
    private function validated(array $input): array
    {
        return Validator::make($input, [...$this->descriptions->rules(),
            'recruitment_mode' => ['required', 'in:open,invitation_only,closed'],
            'inviter_role' => ['required', 'in:leader,vice_leader,member'],
            'minimum_level' => ['required', 'integer', 'min:1', 'max:1000000'],
            'premium_required' => ['required', 'boolean']])->validate();
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws QueryException If the local settings or operation audit cannot be committed together.
     * @throws JsonEncodingException If the before/after settings cannot be serialized by Eloquent.
     * @throws HttpException If the guild becomes source-missing or belongs to another source profile.
     * @throws ModelNotFoundException If the guild row disappears before its lock is acquired.
     * @throws PDOException If the settings transaction cannot begin, commit or roll back.
     * @throws Throwable If a settings transaction lifecycle listener propagates another failure.
     */
    private function persist(GameGuild $guild, array $input, ?int $userId, ?int $adminId, ?string $reason,
        string $actorName): void
    {
        $this->database->connection('app')->transaction(function () use ($guild, $input, $userId,
            $adminId, $reason, $actorName): void {
            $current = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->source_missing_at === null && $current->deleted_at === null
                && $current->only(array_keys($this->configuration->scope())) === $this->configuration->scope(), 409);
            abort_if($current->name_hold_operation_id !== null, 409, 'The guild must change its name.');
            $before = $current->only(array_keys($input));
            $current->update($input);
            $operation = GuildOperation::query()->create([...$this->configuration->scope(),
                'operation_key' => (string) Str::ulid(), 'user_id' => $userId, 'admin_id' => $adminId,
                'guild_id' => $current->id, 'action' => 'settings', 'state' => 'confirmed',
                'reason' => $reason, 'payload' => ['before' => $before, 'after' => $input]]);
            $this->activity->settings($current, $operation->operation_key, $actorName, $before);
        });
    }
}
