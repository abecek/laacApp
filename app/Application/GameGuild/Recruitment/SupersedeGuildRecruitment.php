<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameGuild\Data\GuildRecruitmentClosureData;
use App\Domain\GameGuild\GuildRecruitmentClosurePolicy;
use App\Domain\GameGuild\GuildRecruitmentClosureReason;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use PDOException;
use Throwable;

/**
 * Coordinates scoped observations, immutable history and local transactions; no source mutation belongs here.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class SupersedeGuildRecruitment
{
    public function __construct(
        private DatabaseManager $database,
        private GuildRecruitmentLocks $locks,
        private GuildRecruitmentClosurePolicy $policy,
    ) {}

    /**
     * Freeze per-character visible request IDs before source observation, excluding subsequently created grants.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     * @return array<array-key, int>
     *
     * @throws QueryException If current scoped grants cannot be observed.
     */
    public function capture(array $scope): array
    {
        return GuildRecruitmentRequest::query()->whereIn('state', ['pending', 'officer_review'])
            ->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))
            ->select('character_id')->selectRaw('MAX(id) AS cutoff_id')->groupBy('character_id')
            ->pluck('cutoff_id', 'character_id')->map(static fn ($value): int => (int) $value)->all();
    }

    /**
     * Reconcile published observations; unknown/processing admissions defer other grants for that target.
     * Nested callers retain projection and retirement atomicity; maintenance uses a short transaction per character.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     * @param  array<array-key, int>  $cutoffs
     *
     * @throws QueryException If observations or audited retirement cannot be read/persisted.
     * @throws JsonEncodingException If an audit cannot be serialized.
     * @throws PDOException If a local transaction cannot begin, commit or roll back.
     * @throws Throwable If model/transaction listeners fail; source publication must then roll back as well.
     */
    public function reconcile(array $scope, array $cutoffs, string $origin = 'snapshot'): void
    {
        foreach ($cutoffs as $characterId => $cutoff) {
            $characterId = (string) $characterId;
            $this->database->connection('app')->transaction(function () use (
                $scope, $characterId, $cutoff, $origin
            ): void {
                $character = $this->locks->character($scope, $characterId);
                if ($this->processing($scope, $characterId)) {
                    return;
                }
                $membership = GameGuildMembership::query()->where($scope)->where('character_id', $characterId)
                    ->whereNull('source_missing_at')->first();
                $joined = $membership === null ? null : GameGuild::query()->where($scope)
                    ->where('external_id', $membership->guild_id)->whereNull('source_missing_at')
                    ->whereNull('deleted_at')->first();
                $deleting = ($character->deletion_pending ?? false) || GameCharacterDeletion::query()
                    ->where($scope)->where('external_character_id', $characterId)
                    ->whereNotIn('state', ['cancelled', 'failed'])->exists();
                $requests = $this->requests($scope, $characterId)->where('id', '<=', $cutoff)
                    ->orderBy('id')->lockForUpdate()->get();
                foreach ($requests as $request) {
                    $reason = $this->observation($request, $character, $joined, $deleting);
                    if ($reason !== null) {
                        $this->retire($scope, $request, $reason, $origin, null);
                    }
                }
            }, 3);
        }
    }

    /**
     * Retire siblings only after an authoritative bridge outcome. The caller owns locks and finalization transaction.
     * Requests created during processing are forbidden by the shared target reservation; processing rows are untouched.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If sibling requests or their audit cannot be persisted.
     * @throws JsonEncodingException If an audit cannot be serialized.
     * @throws Throwable If a request/audit model listener fails inside finalization.
     */
    public function afterOutcome(array $scope, string $characterId, GuildRecruitmentClosureData $reason,
        string $bridgeId, ?int $onlyGuildId = null): void
    {
        $requests = $this->requests($scope, $characterId)
            ->when($onlyGuildId !== null, fn ($query) => $query->where('guild_id', $onlyGuildId));
        foreach ($requests->orderBy('id')->lockForUpdate()->get() as $request) {
            $this->retire($scope, $request, $reason, 'bridge', $bridgeId);
        }
    }

    /**
     * Include archived guilds for processing detection: restore/identity changes must not release uncertain consent.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If processing markers cannot be read.
     */
    private function processing(array $scope, string $characterId): bool
    {
        return GuildRecruitmentRequest::query()->where('character_id', $characterId)->where('state', 'processing')
            ->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))->exists()
            || $this->database->connection('app')->table('guild_character_reservations')
                ->where([...$scope, 'character_id' => $characterId])->exists();
    }

    /**
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     * @return Builder<GuildRecruitmentRequest>
     */
    private function requests(array $scope, string $characterId): Builder
    {
        return GuildRecruitmentRequest::query()->where('character_id', $characterId)
            ->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))
            ->whereIn('state', ['pending', 'officer_review']);
    }

    /**
     * Never infer a historical owner for legacy grants; missing character rows alone do not prove deletion.
     *
     * @throws QueryException If the referenced local guild cannot be read.
     */
    private function observation(GuildRecruitmentRequest $request, ?GameCharacter $character,
        ?GameGuild $joined, bool $deleting): ?GuildRecruitmentClosureData
    {
        if ($joined !== null) {
            return new GuildRecruitmentClosureData(GuildRecruitmentClosureReason::JoinedGuild,
                $joined->id, $joined->name);
        }
        if (GameGuild::query()->whereKey($request->guild_id)->where(fn ($query) => $query
            ->whereNotNull('source_missing_at')->orWhereNotNull('deleted_at'))->exists()) {
            return new GuildRecruitmentClosureData(GuildRecruitmentClosureReason::GuildUnavailable);
        }
        if ($character !== null && $character->source_missing_at === null && $request->target_account_id !== null
            && $request->target_account_id !== $character->external_account_id) {
            return new GuildRecruitmentClosureData(GuildRecruitmentClosureReason::OwnershipChanged);
        }

        return $deleting ? new GuildRecruitmentClosureData(GuildRecruitmentClosureReason::CharacterDeletion) : null;
    }

    /**
     * Idempotency follows the locked live-state predicate; do not invent a cancelling character for a system event.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If terminal state and its audit cannot be saved.
     * @throws JsonEncodingException If the audit cannot be serialized.
     * @throws Throwable If a request/audit model listener fails.
     */
    private function retire(array $scope, GuildRecruitmentRequest $request, GuildRecruitmentClosureData $reason,
        string $origin, ?string $bridgeId): void
    {
        $state = $this->policy->state($request->state, $reason->reason,
            $request->expires_at !== null && $request->expires_at->isPast());
        if ($state === null) {
            return;
        }
        $fields = ['state', 'active_key', 'decided_at', 'superseded_reason', 'superseded_from_state',
            'superseded_by_guild_id', 'superseded_guild_name'];
        $before = $request->only($fields);
        $request->update(['state' => $state, 'active_key' => null, 'decided_at' => now(),
            'superseded_from_state' => $state === 'superseded' ? $request->state : null,
            'superseded_reason' => $state === 'superseded' ? $reason->reason->value : null,
            'superseded_by_guild_id' => $state === 'superseded' ? $reason->guildId : null,
            'superseded_guild_name' => $state === 'superseded' ? $reason->guildName : null]);
        GuildOperation::query()->create([...$scope, 'guild_id' => $request->guild_id,
            'operation_key' => (string) Str::ulid(), 'action' => 'recruitment_'.$state, 'state' => 'confirmed',
            'payload' => ['request_id' => $request->id, 'character_id' => $request->character_id,
                'origin' => $origin, 'bridge_id' => $bridgeId, 'before' => $before,
                'after' => $request->only($fields)]]);
    }
}
