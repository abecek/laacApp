<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildWarAgreement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ManageGuildWar
{
    public function __construct(
        private DatabaseManager $database,
        private GuildWarConfiguration $rules,
        private GuildConfiguration $configuration,
        private GuildWarAuthority $authority,
        private GuildActionLimiter $limiter,
        private GuildLifecycleGuard $guard,
        private GuildWarTransitions $transitions,
        private GuildWarJournal $journal,
        private GuildWarStakeHandlerInterface $stakes,
    ) {}

    /**
     * Persist immutable bilateral consent separately from source tables that clear pending wars on engine startup.
     *
     * @throws AuthorizationException If the verified account is not the current source leader.
     * @throws GuildActionRejectedException If either guild or pair is unavailable.
     * @throws ValidationException If submitted presets/mode or rate limits reject the request.
     * @throws InvalidArgumentException If operator rules are invalid.
     * @throws QueryException If identity, pair reservation or journal persistence fails.
     * @throws GameDriverOperationException If the source authority driver cannot initialize.
     * @throws JsonEncodingException If model snapshots or journal payloads cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws RuntimeException If the source membership read exceeds its bound.
     * @throws Throwable If source reads, model serialization or transaction lifecycle extensions fail.
     */
    public function declare(
        User $user,
        int $guildId,
        int $enemyId,
        int $days,
        int $frags,
        string $mode = 'consensual',
    ): GuildWarAgreement {
        if (! $this->configuration->allowsNewWars()) {
            throw new GuildActionRejectedException('Guild wars are set to read only.');
        }
        $leader = $this->authority->leader($user, $guildId);
        $this->limiter->management($user);
        $terms = $this->rules->terms($days, $frags);
        if ($guildId === $enemyId || ! in_array($mode, ['consensual', 'unilateral'], true)
            || ($mode === 'unilateral' && ! config('game-guild-wars.unilateral_enabled'))) {
            throw new GuildActionRejectedException('This war declaration is not allowed.');
        }

        return $this->database->connection('app')->transaction(
            fn () => $this->create($user, $leader, $enemyId, $terms, $mode), 3,
        );
    }

    /**
     * Recheck ownership before acquiring the same ordered guild locks used by declarations and lifecycle writers.
     *
     * @throws AuthorizationException If the actor does not own the selected side's source leader.
     * @throws ModelNotFoundException If a scoped agreement or guild disappeared.
     * @throws GuildActionRejectedException If state, identity, lifecycle or timing changed.
     * @throws ValidationException If the account rate limit is exceeded.
     * @throws QueryException If identities, conditions or audit data cannot be read/persisted.
     * @throws GameDriverOperationException If the source authority driver cannot initialize.
     * @throws InvalidArgumentException If source or rate-limit configuration is malformed.
     * @throws JsonEncodingException If journal/result data cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws RuntimeException If the source membership exceeds its bound.
     * @throws Throwable If source reads, persistence or transaction/model extensions fail.
     */
    public function act(User $user, int $agreementId, int $guildId, string $action): void
    {
        if ($action === 'accept' && ! $this->configuration->allowsNewWars()) {
            throw new GuildActionRejectedException('Guild wars are set to read only.');
        }
        $guild = $this->authority->leader($user, $guildId);
        $this->limiter->management($user);
        $this->database->connection('app')->transaction(
            fn () => $this->execute($user, $agreementId, $guild, $action), 3,
        );
    }

    /**
     * Create under ordered pair locks; the unique active_pair is an additional parallel-worker backstop.
     *
     * @param  array<string, mixed>  $terms
     *
     * @throws GuildActionRejectedException If the pair is unavailable or a real stake is requested.
     * @throws QueryException If pair locking or agreement/audit persistence fails.
     * @throws JsonEncodingException If immutable terms, identities or journal data cannot be encoded.
     * @throws Throwable If persistence/model listeners fail in the caller's transaction.
     */
    private function create(User $user, GameGuild $leader, int $enemyId, array $terms, string $mode): GuildWarAgreement
    {
        $guilds = GameGuild::query()->where($this->configuration->scope())
            ->whereIn('id', [$leader->id, $enemyId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $one = $guilds->get($leader->id);
        $two = $guilds->get($enemyId);
        if (! $one || ! $two || $one->leader_id !== $leader->leader_id) {
            throw new GuildActionRejectedException('The guild identity or leadership changed.');
        }
        $this->guard->mutable($one);
        $this->guard->mutable($two);
        $pair = hash('sha256', min($one->id, $two->id).':'.max($one->id, $two->id));
        if (GuildWarAgreement::query()->where('active_pair', $pair)->exists() || $this->sourceWar($one, $two)) {
            throw new GuildActionRejectedException('A war or proposal between these guilds already exists.');
        }
        $war = GuildWarAgreement::query()->create([...$this->configuration->scope(),
            'guild_one_id' => $one->id, 'guild_two_id' => $two->id, 'active_pair' => $pair,
            'identities' => ['one' => $this->authority->identity($one), 'two' => $this->authority->identity($two)],
            'terms' => $terms, 'mode' => $mode, 'user_id' => $user->id,
            'state' => $mode === 'unilateral' ? 'scheduled' : 'proposed',
            'scheduled_at' => $mode === 'unilateral' ? now()->addMinutes($terms['notice_minutes']) : null,
            'expires_at' => now()->addHours($terms['proposal_ttl_hours'])]);
        $this->stakes->reserve($this->journal->stakeContext($war, 'reserve'));
        $this->journal->record($war, 'declared', $user->id, data: ['stake_action' => 'reserve']);

        return $war;
    }

    /**
     * Recheck ownership before acquiring the same ordered guild locks used by declarations and lifecycle writers.
     *
     * @throws AuthorizationException If the actor does not own the selected side's source leader.
     * @throws ModelNotFoundException If a scoped agreement or guild disappeared.
     * @throws GuildActionRejectedException If state, identity, lifecycle or timing changed.
     * @throws QueryException If locked identities or agreement/audit persistence fails.
     * @throws JsonEncodingException If end intent or journal data cannot be encoded.
     * @throws Throwable If local model lifecycle extensions fail.
     */
    private function execute(User $user, int $agreementId, GameGuild $guild, string $action): void
    {
        $selection = GuildWarAgreement::query()->where($this->configuration->scope())->findOrFail($agreementId);
        $guilds = GameGuild::query()->whereIn('id', [$selection->guild_one_id, $selection->guild_two_id])
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($guilds as $current) {
            $this->guard->mutable($current);
        }
        $war = GuildWarAgreement::query()->lockForUpdate()->findOrFail($agreementId);
        $side = $guild->id === $war->guild_one_id ? 1 : ($guild->id === $war->guild_two_id ? 2 : 0);
        if ($side === 0 || $guilds->count() !== 2) {
            throw new AuthorizationException;
        }
        foreach ($guilds as $current) {
            $this->assertIdentity($war, $current);
        }
        $this->transitions->apply($war, $action, $side, $user->id);
        if ($war->state === 'end_pending') {
            $war->pending_result = [...$war->pending_result,
                'actor' => ['guild' => $guild->external_id, 'character' => $guild->leader_id]];
        }
        $war->save();
        if ($war->active_pair === null) {
            $this->stakes->release($this->journal->stakeContext($war, 'release'));
        }
        $this->journal->record($war, $action, $user->id);
    }

    /** @throws GuildActionRejectedException If an incarnation changed or proposal leadership consent is stale. */
    private function assertIdentity(GuildWarAgreement $war, GameGuild $guild): void
    {
        $key = $guild->id === $war->guild_one_id ? 'one' : 'two';
        $identity = $this->authority->identity($guild);
        $expected = $war->identities[$key];
        if ($identity['id'] !== $expected['id'] || $identity['created'] !== $expected['created']
            || ($war->state === 'proposed' && $identity['owner'] !== $expected['owner'])) {
            throw new GuildActionRejectedException('The guild identity or leadership changed.');
        }
    }

    /**
     * Existing imported active wars also reserve a pair, even without a LAAC agreement.
     *
     * @throws QueryException If the local source-war projection cannot be read.
     */
    private function sourceWar(GameGuild $one, GameGuild $two): bool
    {
        return GameGuildWar::query()->where($this->configuration->scope())->where('state', 'active')
            ->whereNull('source_missing_at')->whereIn('guild_one_id', [$one->external_id, $two->external_id])
            ->whereIn('guild_two_id', [$one->external_id, $two->external_id])->exists();
    }
}
