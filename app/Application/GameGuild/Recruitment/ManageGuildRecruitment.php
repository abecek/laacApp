<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Access\GuildBurstLimiter;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ManageGuildRecruitment
{
    /**
     * Keep authorization, source verification and persistence guards explicit in this workflow coordinator.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        private GuildActorAccess $access,
        private VerifyGuildOfficer $officers,
        private GuildConfiguration $configuration,
        private DatabaseManager $database,
        private RateLimiter $limiter,
        private PublicCharacterEligibility $publicCharacters,
        private GuildRecruitmentActors $actors,
        private GuildRecruitmentLocks $locks,
        private GuildCharacterReservations $reservations,
        private VerifyGuildRecruitmentRequirements $requirements,
        private GuildLifecycleGuard $lifecycle,
        private RecordGuildInvitationMail $invitationMail,
        private RecordGuildActivity $activity,
        private GuildBurstLimiter $bursts,
    ) {}

    /**
     * Applications require current source level/premium, but never prove an engine membership change.
     *
     * @throws AuthorizationException If the candidate is not currently owned and eligible for portal actions.
     * @throws ValidationException If the message or request rate is invalid.
     * @throws GuildActionRejectedException If recruitment, membership or current source requirements reject submission.
     * @throws QueryException If the application and audit cannot be saved together.
     * @throws JsonEncodingException If the application audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If request-rate or expiration settings are malformed.
     * @throws ModelNotFoundException If the guild disappears before the request is saved.
     * @throws PDOException If the request transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction listeners or source-error reporting extensions propagate a failure.
     */
    public function apply(User $actor, GameGuild $guild, int $characterId, string $message): void
    {
        $character = $this->access->character($actor, $characterId);
        $this->throttle($actor);
        $this->validGuild($guild);
        if ($guild->recruitment_mode !== 'open') {
            throw new GuildActionRejectedException('This guild only accepts invitations or recruitment is closed.');
        }
        $this->nonMember($character->external_character_id);
        $this->record($guild, $character, 'application', $message, $actor->id, $actor->id);
    }

    /**
     * Invitations require current source level/premium even when the recipient has no portal account yet.
     *
     * @throws AuthorizationException If current source membership does not allow invitations.
     * @throws GameDriverOperationException If the source driver cannot initialize for the sender-role check.
     * @throws ValidationException If the invitation text/rate is invalid.
     * @throws GuildActionRejectedException If the target or current source requirements reject the invitation.
     * @throws QueryException If source authorization or local audit fails.
     * @throws JsonEncodingException If the invitation audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If request-rate or expiration settings are malformed.
     * @throws ModelNotFoundException If the guild disappears before the invitation is saved.
     * @throws PDOException If the invitation transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction listeners or source-error reporting extensions propagate a failure.
     */
    public function invite(User $actor, GameGuild $guild, string $characterName, string $message,
        int $inviterCharacterId): void
    {
        $this->throttle($actor);
        $selection = $this->actors->selected($actor, $guild, $inviterCharacterId);
        $inviter = $selection->character;
        $this->validGuild($guild);
        if ($guild->recruitment_mode === 'closed') {
            throw new GuildActionRejectedException('Recruitment is closed.');
        }
        $candidates = $this->publicCharacters->queryForServer($guild->server_key)
            ->where('driver_key', $guild->driver_key)->where('driver_profile', $guild->driver_profile)
            ->where('name_normalized', mb_strtolower(trim($characterName)))->whereNull('source_missing_at')
            ->where('deletion_pending', false)->where('privileged', false)->limit(2)->get();
        if ($candidates->count() !== 1) {
            throw new GuildActionRejectedException('The invited character is unavailable or ambiguous.');
        }
        $candidate = $candidates->first();
        $this->nonMember($candidate->external_character_id);
        $state = $selection->role === 'member' ? 'officer_review' : 'pending';
        $this->record($guild, $candidate, 'invitation', $message, null,
            $actor->id, $state, $inviter);
    }

    /**
     * Reject/cancel and proposal approval update portal consent only; admission uses its separate bridge workflow.
     *
     * @throws AuthorizationException If the actor is neither current owner nor authorized source officer.
     * @throws GameDriverOperationException If the source driver cannot initialize for an officer decision.
     * @throws GuildActionRejectedException If the grant is no longer actionable or the requested transition is invalid.
     * @throws QueryException If request state/audit cannot be committed together.
     * @throws JsonEncodingException If the decision audit cannot be serialized by Eloquent.
     * @throws ValidationException If repeated recruitment mutations exceed the account's allowance.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws ModelNotFoundException If the guild or request disappears before locking.
     * @throws PDOException If the decision transaction cannot begin, commit or roll back.
     * @throws Throwable If a decision transaction lifecycle listener propagates another failure.
     */
    public function decide(User $actor, GuildRecruitmentRequest $request, string $decision,
        ?int $cancelCharacterId = null): void
    {
        $this->access->user($actor);
        $this->throttle($actor);
        $guild = GameGuild::query()->findOrFail($request->guild_id);
        $this->validGuild($guild);
        $this->authorizeDecision($actor, $guild, $request, $decision);
        $canceller = match ($decision) {
            'cancel' => $this->access->characters($actor)->firstWhere('external_character_id', $request->character_id),
            'cancel_invitation' => $this->actors->selected($actor, $guild,
                $cancelCharacterId ?? 0, GuildRecruitmentAction::Cancel)->character,
            default => null,
        };
        if (in_array($decision, ['cancel', 'cancel_invitation'], true) && $canceller === null) {
            throw new AuthorizationException;
        }
        $this->database->connection('app')->transaction(function () use (
            $request, $actor, $decision, $guild, $canceller
        ): void {
            $this->locks->character($this->configuration->scope(), $request->character_id, $guild->id);
            $currentGuild = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $this->validGuild($currentGuild);
            $current = GuildRecruitmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->pendingDecision($current, $decision);
            $fields = ['state', 'decided_at', 'cancelled_by_character_id', 'cancelled_by_character_name'];
            $before = $current->only($fields);
            $state = match ($decision) {
                'cancel', 'cancel_invitation' => 'cancelled', 'reject' => 'rejected', default => 'pending',
            };
            $current->update(['state' => $state,
                'cancelled_by_character_id' => $canceller?->external_character_id,
                'cancelled_by_character_name' => $canceller?->name,
                'active_key' => $state === 'pending' ? $current->active_key : null,
                'decided_at' => $state === 'pending' ? null : now()]);
            $this->audit($guild, $actor->id, 'recruitment_'.$decision, ['request_id' => $current->id,
                'before' => $before, 'after' => $current->only($fields)]);
            $this->invitationMail->record($currentGuild, $current);
            $this->activity->invitation($currentGuild, $current);
        });
    }

    /**
     * @throws AuthorizationException If a candidate owner or current guild officer cannot authorize the action.
     * @throws GuildActionRejectedException If admission is attempted without engine integration.
     * @throws QueryException If current source officer authority cannot be checked.
     * @throws GameDriverOperationException If the source driver cannot initialize for an officer-role check.
     */
    private function authorizeDecision(User $actor, GameGuild $guild, GuildRecruitmentRequest $request,
        string $decision): void
    {
        if ($decision === 'cancel') {
            $owned = $this->access->characters($actor)->pluck('external_character_id')->all();
            if (! in_array($request->character_id, $owned, true)) {
                throw new AuthorizationException;
            }
        } elseif (! in_array($this->officers->role($actor, $guild), ['leader', 'vice_leader'], true)) {
            throw new AuthorizationException;
        }
        if (! in_array($decision, ['reject', 'cancel', 'cancel_invitation', 'approve_invitation'], true)) {
            throw new GuildActionRejectedException('Joining a guild requires engine integration and is not enabled.');
        }
        if (($decision === 'reject' && $request->kind === 'invitation')
            || ($decision === 'cancel_invitation' && $request->kind !== 'invitation')) {
            throw new GuildActionRejectedException('Select an authorized character to cancel this invitation.');
        }
    }

    /** @throws GuildActionRejectedException If this decision cannot transition the current pending request. */
    private function pendingDecision(GuildRecruitmentRequest $request, string $decision): void
    {
        if (! in_array($request->state, ['pending', 'officer_review'], true)
            || ($request->expires_at !== null && $request->expires_at->isPast())) {
            throw new GuildActionRejectedException('This recruitment request is no longer pending.');
        }
        if ($decision === 'approve_invitation'
            && ($request->kind !== 'invitation' || $request->state !== 'officer_review')) {
            throw new GuildActionRejectedException('This invitation does not require officer approval.');
        }
    }

    /**
     * @throws GuildActionRejectedException If source identity disappeared or the public module was disabled.
     */
    private function validGuild(GameGuild $guild): void
    {
        $this->lifecycle->mutable($guild);
        if (! $this->configuration->enabled('management_enabled') || $guild->source_missing_at !== null
            || $guild->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()) {
            throw new GuildActionRejectedException('The guild is unavailable.');
        }
    }

    /**
     * @throws ValidationException If repeated recruitment mutations exceed the shared per-account allowance.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws Throwable If the shared-cache atomic burst lock or limiter storage fails.
     */
    private function throttle(User $actor): void
    {
        $this->bursts->hit('account', $actor->id);
        $key = 'guild-recruitment:'.$actor->id;
        if ($this->limiter->tooManyAttempts($key, $this->configuration->number('requests_per_hour', 1, 1000))) {
            throw ValidationException::withMessages([
                'message' => __('Too many guild requests. Please try again later.'),
            ]);
        }
        $this->limiter->hit($key, 3600);
    }

    /**
     * @throws GuildActionRejectedException If the current local projection already observes a guild membership.
     * @throws QueryException If current local membership cannot be read.
     */
    private function nonMember(string $characterId): void
    {
        if (GameGuildMembership::query()->where($this->configuration->scope())->where('character_id', $characterId)
            ->whereNull('source_missing_at')->exists()) {
            throw new GuildActionRejectedException('The character already belongs to a guild.');
        }
    }

    /**
     * @throws ValidationException If the optional plain-text message is too long.
     * @throws GuildActionRejectedException If a live grant exists or current source requirements cannot be satisfied.
     * @throws QueryException If the application/invitation and audit cannot be committed.
     * @throws JsonEncodingException If the request audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If the invitation lifetime is malformed.
     * @throws ModelNotFoundException If the guild disappears before the request is locked.
     * @throws PDOException If the request transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction listeners or source-error reporting extensions propagate a failure.
     */
    private function record(GameGuild $guild, GameCharacter $character, string $kind, string $message,
        ?int $userId, int $actorId, string $state = 'pending', ?GameCharacter $inviter = null): void
    {
        Validator::make(['message' => $message], ['message' => ['nullable', 'string', 'max:2000']])->validate();
        $this->database->connection('app')->transaction(function () use ($guild, $character, $kind, $message,
            $userId, $actorId, $state, $inviter): void {
            $fresh = $this->locks->character($this->configuration->scope(), $character->external_character_id,
                $guild->id);
            if ($fresh === null || $fresh->source_missing_at !== null || $fresh->deletion_pending || $fresh->privileged
                || $fresh->external_account_id !== $character->external_account_id) {
                throw new GuildActionRejectedException('The character is protected or pending deletion.');
            }
            $this->reservations->assertAvailable($fresh);
            $characterId = $fresh->external_character_id;
            $this->nonMember($characterId);
            $currentGuild = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $this->validGuild($currentGuild);
            if ($currentGuild->only(['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required'])
                !== $guild->only(['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required'])) {
                throw new GuildActionRejectedException('Guild recruitment settings changed. Please try again.');
            }
            $key = $guild->id.':'.$characterId;
            $this->requirements->verify($currentGuild, $fresh);
            GuildRecruitmentRequest::query()->where('active_key', $key)->whereNotNull('expires_at')
                ->whereIn('state', ['pending', 'officer_review'])
                ->where('expires_at', '<=', now())->update(['active_key' => null, 'state' => 'expired']);
            if (GuildRecruitmentRequest::query()->where('active_key', $key)->exists()) {
                throw new GuildActionRejectedException(
                    'A pending request already exists for this character and guild.');
            }
            $request = GuildRecruitmentRequest::query()->create(['guild_id' => $guild->id,
                'target_account_id' => $fresh->external_account_id,
                'character_id' => $characterId, 'user_id' => $userId, 'actor_user_id' => $actorId,
                'invited_by_character_id' => $inviter?->external_character_id,
                'invited_by_character_name' => $inviter?->name,
                'kind' => $kind, 'state' => $state, 'message' => $message, 'active_key' => $key,
                'expires_at' => now()->addDays($this->configuration->number('invitation_days', 1, 365))]);
            $this->audit($guild, $actorId, 'recruitment_'.$kind, ['request_id' => $request->id,
                'after' => $request->only(['character_id', 'kind', 'state', 'message', 'expires_at',
                    'invited_by_character_id', 'invited_by_character_name'])]);
            $this->invitationMail->record($currentGuild, $request);
            $this->activity->invitation($currentGuild, $request);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws QueryException If the operation journal cannot be persisted in the caller's transaction.
     */
    private function audit(GameGuild $guild, int $actorId, string $action, array $payload): void
    {
        GuildOperation::query()->create([...$this->configuration->scope(), 'guild_id' => $guild->id,
            'operation_key' => (string) Str::ulid(), 'user_id' => $actorId, 'action' => $action,
            'state' => 'confirmed', 'payload' => $payload]);
    }
}
