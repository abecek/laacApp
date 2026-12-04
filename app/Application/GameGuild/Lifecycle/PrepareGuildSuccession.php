<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameGuild\GuildSuccessionPolicy;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class PrepareGuildSuccession
{
    public function __construct(
        private GuildConfiguration $configuration,
        private GuildSuccessionPolicy $policy,
        private GuildLifecycleIntents $intents,
        private DatabaseManager $database,
    ) {}

    /**
     * Choose by source eligibility plus reliable portal tenure; online state never changes candidate priority.
     *
     * @throws QueryException If membership or intent metadata cannot be read/persisted.
     * @throws Throwable If transaction/model listeners fail.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    public function prepare(GameGuild $guild, GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): bool
    {
        $ranking = $this->candidates($guild, $source);
        $target = $this->policy->select($ranking);
        if ($target === null) {
            $this->attention($guild, $intent);

            return false;
        }
        $armed = $this->arm($guild, $intent, $target, $ranking);
        $intent->refresh();

        return $armed;
    }

    /**
     * @return list<array{id: string, level: int, eligible: bool, joined_at: int|null}>
     *
     * @throws QueryException If current local tenure/deletion evidence cannot be read.
     */
    private function candidates(GameGuild $guild, GuildLifecycleSnapshotData $source): array
    {
        $dates = GameGuildMembership::query()->where($this->configuration->scope())
            ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')->get()->keyBy('character_id');
        $blocked = GameCharacterDeletion::query()->where($this->configuration->scope())
            ->whereNotIn('state', ['cancelled', 'failed'])->pluck('external_character_id')->all();
        $candidates = [];
        foreach ($source->members as $member) {
            if ($member['role'] !== 2 || $member['id'] === $source->owner) {
                continue;
            }
            $candidates[] = ['id' => $member['id'], 'level' => $member['level'],
                'eligible' => $member['eligible'] && ! in_array($member['id'], $blocked, true),
                'joined_at' => $this->joinedAt($guild, $dates->get($member['id']))];
        }

        return $candidates;
    }

    /** Unknown, impossible or foreign-incarnation dates cannot establish continuous membership priority. */
    private function joinedAt(GameGuild $guild, ?GameGuildMembership $membership): ?int
    {
        $date = $membership?->joined_at;

        return $date !== null && $date >= $guild->source_created_at && $date <= time()
            && $membership->joined_guild_birth === $guild->source_created_at
            && $membership->joined_provenance === 'bridge_acknowledgement' ? $date : null;
    }

    /**
     * Release guild-wide consent so an administrator can intervene when no eligible vice exists.
     *
     * @throws QueryException If attention state/audit persistence fails.
     * @throws Throwable If transaction/model listeners fail.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    private function attention(GameGuild $guild, GuildLifecycleOperation $intent): void
    {
        $this->database->connection('app')->transaction(function () use ($guild, $intent): void {
            $currentGuild = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $current = GuildLifecycleOperation::query()->lockForUpdate()->findOrFail($intent->id);
            if (! in_array($current->state, ['waiting', 'attention'], true) || $current->bridge_operation_id !== null) {
                return;
            }
            $changed = $current->state !== 'attention';
            $current->update(['state' => 'attention', 'active_guild_id' => null, 'target_id' => null]);
            $currentGuild->update(['leadership_attention' => true]);
            if ($changed) {
                $this->intents->audit($guild, $current, 'attention');
            }
        }, 3);
    }

    /**
     * @param  list<array{id: string, level: int, eligible: bool, joined_at: int|null}>  $ranking
     *
     * @throws QueryException If consent/ranking state cannot be persisted.
     * @throws Throwable If transaction/model listeners fail.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    private function arm(GameGuild $guild, GuildLifecycleOperation $intent, string $target, array $ranking): bool
    {
        return $this->database->connection('app')->transaction(function () use (
            $guild, $intent, $target, $ranking,
        ): bool {
            $currentGuild = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $current = GuildLifecycleOperation::query()->lockForUpdate()->findOrFail($intent->id);
            if (! in_array($current->state, ['waiting', 'attention'], true)
                || GuildLifecycleOperation::query()->where('active_guild_id', $guild->id)
                    ->whereKeyNot($current->id)->exists()) {
                return false;
            }
            $pool = array_values(array_filter($ranking, static fn ($row): bool => $row['eligible']));
            $current->update(['state' => 'waiting', 'active_guild_id' => $guild->id, 'target_id' => $target,
                'evidence' => [...$current->evidence, 'candidates' => $pool]]);
            $currentGuild->update(['leadership_attention' => false]);

            return true;
        }, 3);
    }
}
