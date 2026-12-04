<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestGuildAdmission
{
    /**
     * Admission coordinates independent security/atomicity guards.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        private GameBridgeConnection $bridge,
        private GuildActorAccess $access,
        private GuildRecruitmentActors $actors,
        private GuildConfiguration $configuration,
        private GuildActionLimiter $limiter,
        private DatabaseManager $database,
        private ReconcileGameBridgeOperation $reconcile,
        private GuildCharacterReservations $reservations,
        private GuildRecruitmentLocks $locks,
        private GuildLifecycleGuard $lifecycle,
    ) {}

    /**
     * Reserve a pending portal grant before delivering an immutable source command; concurrent cancellation loses.
     *
     * @throws GuildActionRejectedException If recruitment is closed or the grant/character is no longer actionable.
     * @throws AuthorizationException If the account/character no longer has current verified authority.
     * @throws ModelNotFoundException If the guild, request, applicant or target disappears.
     * @throws GameBridgeException If no fresh compatible source consumer is available.
     * @throws GameDriverOperationException If the active profile cannot initialize.
     * @throws ValidationException If the management rate limit is exceeded.
     * @throws InvalidArgumentException If recruitment bounds are malformed.
     * @throws JsonException If the immutable command cannot be encoded losslessly.
     * @throws JsonEncodingException If the audit payload cannot be serialized by its Eloquent cast.
     * @throws QueryException If reading ownership or persisting the local intent fails.
     * @throws PDOException If the local intent transaction cannot begin, commit or roll back.
     * @throws Throwable If a local intent transaction lifecycle listener propagates another failure.
     */
    public function request(User $actor, GuildRecruitmentRequest $request, ?int $officerId = null): void
    {
        $this->access->user($actor);
        $this->limiter->management($actor);
        $this->bridge->requireOperation($this->configuration->bridgeOperation('guild.join.v1'));
        $operation = $this->database->connection('app')->transaction(function () use (
            $actor, $request, $officerId
        ): GameBridgeOperation {
            $selection = GuildRecruitmentRequest::query()->findOrFail($request->id);
            $target = $this->locks->character($this->configuration->scope(), $selection->character_id,
                $selection->guild_id);
            $guild = GameGuild::query()->where($this->configuration->scope())->whereKey($selection->guild_id)
                ->whereNull('source_missing_at')->lockForUpdate()->firstOrFail();
            $current = GuildRecruitmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->lifecycle->mutable($guild);
            if (! $this->configuration->enabled('management_enabled') || $current->state !== 'pending'
                || $current->expires_at === null || $current->expires_at->isPast()) {
                throw new GuildActionRejectedException('This recruitment request is no longer pending.');
            }
            if ($guild->recruitment_mode === 'closed') {
                throw new GuildActionRejectedException('Recruitment is closed.');
            }
            [$target, $officer] = $this->eligibleTarget($actor, $guild, $current, $target, $officerId);
            $payload = json_encode(['request_id' => $current->id, 'character_id' => $target->external_character_id,
                'account_id' => $target->external_account_id, 'guild_id' => $guild->external_id,
                'guild_created' => (string) $guild->data['creationdata'], 'actor_id' => $officer->external_character_id,
                'actor_account' => $officer->external_account_id,
                'authority' => $current->kind === 'invitation' ? 'owner' : 'officer',
                'minimum_level' => (int) $guild->minimum_level, 'premium_required' => (bool) $guild->premium_required,
                'maximum_members' => $this->configuration->number('maximum_members')], JSON_THROW_ON_ERROR);
            $expiry = min($current->expires_at->timestamp,
                time() + max(30, min(600, (int) config('game-bridge.command_ttl_seconds', 120))));
            $operation = GameBridgeOperation::query()->create([...$this->configuration->scope(),
                'id' => (string) Str::ulid(), 'user_id' => $actor->id,
                'operation' => $this->configuration->bridgeOperation('guild.join.v1'),
                'payload' => $payload, 'payload_hash' => hash('sha256', $payload), 'expires_at' => $expiry]);
            $this->reservations->acquire($target, $operation->id);
            $current->update(['state' => 'processing', 'bridge_operation_id' => $operation->id,
                'active_key' => $guild->id.':'.$target->external_character_id,
                'admission_result_code' => null]);
            GuildOperation::query()->create([...$this->configuration->scope(), 'guild_id' => $guild->id,
                'operation_key' => (string) Str::ulid(), 'user_id' => $actor->id,
                'action' => 'guild_join_requested', 'state' => 'prepared',
                'payload' => ['bridge_id' => $operation->id, 'request_id' => $current->id,
                    'character_id' => $target->external_character_id, 'actor_id' => $officer->external_character_id]]);

            return $operation;
        }, 3);
        $this->reconcile->run($operation);
    }

    /**
     * Authorize before disclosing target eligibility; bind consent to its recorded account and locked local identity.
     *
     * @return array{GameCharacter, GameCharacter}
     *
     * @throws GuildActionRejectedException If the original target/account is unavailable or already a member.
     * @throws AuthorizationException If current ownership or the selected officer cannot authorize admission.
     * @throws ModelNotFoundException If the original applicant disappeared.
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws QueryException If scoped eligibility cannot be read.
     */
    private function eligibleTarget(User $actor, GameGuild $guild, GuildRecruitmentRequest $request,
        ?GameCharacter $target, ?int $officerId): array
    {
        if ($target === null || $target->source_missing_at !== null) {
            throw new GuildActionRejectedException('The character or its ownership has changed.');
        }
        $officer = $this->authorizer($actor, $guild, $request, $target, $officerId);
        if ($request->target_account_id !== null && $request->target_account_id !== $target->external_account_id) {
            throw new GuildActionRejectedException('The character or its ownership has changed.');
        }
        if (GameGuildMembership::query()->where($this->configuration->scope())
            ->where('character_id', $target->external_character_id)->whereNull('source_missing_at')->exists()) {
            throw new GuildActionRejectedException('The character already belongs to a guild.');
        }

        return [$target, $officer];
    }

    /**
     * Verify the approving character, and preserve the original applicant's current verified ownership.
     *
     * @throws AuthorizationException If source authority or verified character ownership has changed.
     * @throws ModelNotFoundException If the original applicant no longer exists.
     * @throws GameDriverOperationException If the source profile cannot initialize for the officer check.
     * @throws QueryException If current ownership/authority cannot be read.
     * @throws GuildActionRejectedException If this record is not an actionable portal grant.
     */
    private function authorizer(User $actor, GameGuild $guild, GuildRecruitmentRequest $request,
        GameCharacter $target, ?int $officerId): GameCharacter
    {
        if ($request->kind === 'invitation') {
            return $this->access->character($actor, $target->id);
        }
        if ($request->kind !== 'application' || $request->user_id === null) {
            throw new GuildActionRejectedException('This recruitment request is no longer pending.');
        }
        $owner = User::query()->findOrFail($request->user_id);
        $this->access->character($owner, $target->id);

        return $this->actors->selected($actor, $guild, $officerId ?? 0, GuildRecruitmentAction::Cancel)->character;
    }
}
