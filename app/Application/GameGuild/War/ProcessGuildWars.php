<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Recovery documents propagated exception types without adding runtime collaborators.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ProcessGuildWars
{
    public function __construct(
        private DatabaseManager $database,
        private GuildConfiguration $configuration,
        private GuildWarJournal $journal,
        private GuildWarStakeHandlerInterface $stakes,
        private PublishGuildWarCommand $publisher,
    ) {}

    /**
     * Bounded recovery continues independently of public visibility; only explicit capabilities permit source writes.
     *
     * @throws QueryException If the agreement scan fails.
     * @throws Throwable If reporting a per-agreement failure fails.
     */
    public function run(): void
    {
        $ids = GuildWarAgreement::query()->where($this->configuration->scope())->whereNotNull('active_pair')
            ->orderBy('updated_at')->orderBy('id')->limit(100)->pluck('id');
        foreach ($ids as $id) {
            try {
                $this->expire((int) $id);
                $this->publisher->run((int) $id);
            } catch (Throwable $exception) {
                report($exception);
            } finally {
                GuildWarAgreement::query()->whereKey($id)->update(['updated_at' => now()]);
            }
        }
    }

    /**
     * Issued envelopes are immutable: expiry never cancels an operation that might already have executed in TFS.
     *
     * @throws QueryException If deadline or journal persistence fails.
     * @throws ModelNotFoundException If an agreement disappears during recovery.
     * @throws GuildActionRejectedException If a real stake needs an unavailable escrow handler.
     * @throws JsonEncodingException If intent or journal data cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If local model/transaction lifecycle listeners fail.
     */
    private function expire(int $id): void
    {
        $this->database->connection('app')->transaction(function () use ($id): void {
            $war = GuildWarAgreement::query()->lockForUpdate()->findOrFail($id);
            $this->missingGuilds($war);
            $this->staleConsent($war);
            $this->automaticEnd($war);
            if ($war->state === 'proposed' && $war->expires_at->lte(now())) {
                $this->stakes->release($this->journal->stakeContext($war, 'release'));
                $war->update(['state' => 'expired', 'active_pair' => null]);
                $this->journal->record($war, 'expired', data: ['stake_action' => 'release']);
            }
            if ($war->peace_expires_at?->lte(now()) && $war->state === 'active') {
                $war->update(['peace_by' => null, 'peace_expires_at' => null]);
                $this->journal->record($war, 'peace_expired');
            }
        }, 3);
    }

    /**
     * Leadership consent cannot be inherited by a successor before a war starts; release unissued stale proposals.
     *
     * @throws QueryException If current leadership or audit persistence cannot be accessed.
     * @throws GuildActionRejectedException If a real stake needs an unavailable escrow handler.
     * @throws JsonEncodingException If the invalidation journal cannot be encoded.
     * @throws Throwable If local model lifecycle listeners fail.
     */
    private function staleConsent(GuildWarAgreement $war): void
    {
        if (! in_array($war->state, ['proposed', 'scheduled'], true) || $war->bridge_operation_id !== null) {
            return;
        }
        foreach (['one' => $war->guild_one_id, 'two' => $war->guild_two_id] as $side => $id) {
            $owner = GameGuild::query()->whereKey($id)->value('leader_id');
            if ($owner !== $war->identities[$side]['owner']) {
                $this->stakes->release($this->journal->stakeContext($war, 'release'));
                $war->update(['state' => 'invalidated', 'active_pair' => null]);
                $this->journal->record($war, 'leadership_consent_changed');

                return;
            }
        }
    }

    /**
     * Ask the source to decide time-limit outcomes; observed source endings need their authoritative receipt too.
     *
     * @throws QueryException If source observations or local end-intent persistence fail.
     * @throws JsonEncodingException If end intent or journal data cannot be encoded.
     * @throws Throwable If local model lifecycle listeners fail.
     */
    private function automaticEnd(GuildWarAgreement $war): void
    {
        if ($war->state !== 'active' || $war->bridge_operation_id !== null) {
            return;
        }
        $sourceEnded = GameGuildWar::query()->where($this->configuration->scope())
            ->where('external_id', $war->external_war_id)->where('state', 'ended')
            ->whereNull('source_missing_at')->exists();
        if ($sourceEnded) {
            $war->update(['state' => 'end_pending', 'pending_result' => null]);
            $this->journal->record($war, 'source_end_verification_requested');

            return;
        }
        if ($war->started_at?->copy()->addDays((int) $war->terms['duration_days'])->lte(now())) {
            $war->update(['state' => 'end_pending',
                'pending_result' => ['outcome' => 'source', 'reason' => 'time_limit']]);
            $this->journal->record($war, 'time_limit_end_requested');
        }
    }

    /**
     * An authoritative guild publication can invalidate proposals, but never invent an applied game-war end.
     *
     * @throws QueryException If local identity observations or end-intent persistence fail.
     * @throws GuildActionRejectedException If a real stake needs an unavailable escrow handler.
     * @throws JsonEncodingException If invalidation/end intent or journal data cannot be encoded.
     * @throws Throwable If model listeners fail inside the caller's transaction.
     */
    private function missingGuilds(GuildWarAgreement $war): void
    {
        $present = GameGuild::query()->whereIn('id', [$war->guild_one_id, $war->guild_two_id])
            ->whereNull('deleted_at')->whereNull('source_missing_at')->get()->filter(function (GameGuild $guild) use (
                $war
            ): bool {
                $side = $guild->id === $war->guild_one_id ? 'one' : 'two';

                return $guild->external_id === $war->identities[$side]['id']
                    && (string) $guild->source_created_at === $war->identities[$side]['created'];
            })->pluck('id');
        if ($present->count() < 2 && $war->bridge_operation_id === null) {
            if (in_array($war->state, ['proposed', 'scheduled'], true)) {
                $this->stakes->release($this->journal->stakeContext($war, 'release'));
                $war->update(['state' => 'invalidated', 'active_pair' => null]);
                $this->journal->record($war, 'guild_missing');
            } elseif ($war->state === 'active') {
                $winner = $present->isEmpty() ? 'draw' : ($present->contains($war->guild_one_id) ? 'one' : 'two');
                $war->update(['state' => 'end_pending',
                    'pending_result' => ['outcome' => $winner, 'reason' => 'guild_deleted']]);
                $this->journal->record($war, 'guild_deleted_end_requested');
            }
        }
    }
}
