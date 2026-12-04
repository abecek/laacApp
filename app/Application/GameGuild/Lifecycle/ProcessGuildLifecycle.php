<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Data\GuildLifecycleIntentData;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ProcessGuildLifecycle
{
    public function __construct(
        private InspectGuildLifecycle $source,
        private GuildConfiguration $configuration,
        private PrepareGuildSuccession $succession,
        private GuildLifecycleIntents $intents,
        private PublishGuildLifecycleCommand $publisher,
        private DatabaseManager $database,
    ) {}

    /**
     * Fair bounded scanning keeps automatic work independent of public module flags and ban snapshot schedules.
     * Each guild failure is isolated; unknown source outcomes retain reservations.
     *
     * @throws QueryException If the scan itself or failure diagnostics cannot be persisted.
     * @throws Throwable If an error-reporting extension fails.
     */
    public function run(): void
    {
        $scope = $this->configuration->scope();
        if ($this->configuration->enabled('lifecycle_enabled')) {
            $this->discoverBatch($scope);
        }
        $pending = GuildLifecycleOperation::query()->where('state', 'waiting')->where('due_at', '<=', now())
            ->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))
            ->orderBy('updated_at')->orderBy('id')->limit(100)->pluck('id');
        foreach ($pending as $id) {
            try {
                $this->process((int) $id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Create one intent per actual indefinite ban/owner/incarnation, without inferring bans from portal status.
     *
     * @throws QueryException If current observations or intent metadata fail.
     * @throws JsonException If the source ban identity cannot be encoded.
     * @throws Throwable If source resolution, bounds, guards or transaction listeners reject the scan.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GameBridgeException If the bridge is disabled, incompatible or unavailable.
     * @throws GuildActionRejectedException If current source or lifecycle prerequisites reject the operation.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    public function discover(int $guildId): void
    {
        $guild = GameGuild::query()->where($this->configuration->scope())->whereNull('deleted_at')
            ->whereNull('source_missing_at')->findOrFail($guildId);
        $snapshot = $this->source->read($guild);
        if ($snapshot === null || $snapshot->owner !== $guild->leader_id) {
            return; // A complete guild publication, not an isolated missing read, owns archival.
        }
        if ($snapshot->permanentBan === null) {
            $guild->update(['leadership_attention' => false]);
            $pending = GuildLifecycleOperation::query()->where('guild_id', $guild->id)->where('mode', 'system')
                ->whereIn('state', ['waiting', 'attention'])->whereNull('bridge_operation_id')->get();
            foreach ($pending as $old) {
                $this->invalidate($guild, $old, 'ban_changed');
            }

            return;
        }
        $key = hash('sha256', json_encode([$this->configuration->scope(), $guild->id, $snapshot->owner,
            $snapshot->permanentBan], JSON_THROW_ON_ERROR));
        $intent = $this->intents->create($guild, new GuildLifecycleIntentData('succession', 'system',
            evidence: ['ban' => $snapshot->permanentBan], eventKey: $key));
        if (in_array($intent->state, ['waiting', 'attention'], true)) {
            $this->process($intent->id);
        }
    }

    /**
     * Recheck current source and deterministic candidate selection before issuing any command.
     *
     * @throws GuildActionRejectedException If a voluntary transfer has stale authority or candidate state.
     * @throws QueryException If observations or intent updates fail.
     * @throws Throwable If source inspection, publication or transaction extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GameBridgeException If the bridge is disabled, incompatible or unavailable.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws JsonException If immutable command evidence cannot be encoded.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    public function process(int $id): void
    {
        $intent = GuildLifecycleOperation::query()->findOrFail($id);
        if (! $this->pending($intent)) {
            return;
        }
        $guild = GameGuild::query()->where($this->configuration->scope())->whereNull('deleted_at')
            ->whereNull('source_missing_at')->find($intent->guild_id);
        if ($guild === null) {
            return;
        }
        $source = $this->source->read($guild);
        if ($source === null || ! $this->prepareConsent($guild, $intent, $source)) {
            return;
        }
        try {
            $this->publisher->run($intent, $source);
        } catch (AuthorizationException) {
            $this->invalidate($guild, $intent, 'authority_changed');
        }
    }

    /**
     * Visit a bounded batch to discover new succession intents.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     */
    private function discoverBatch(array $scope): void
    {
        $ids = GameGuild::query()->where($scope)->whereNull('deleted_at')->whereNull('source_missing_at')
            ->orderBy('lifecycle_checked_at')->orderBy('id')->limit(100)->pluck('id');
        foreach ($ids as $id) {
            try {
                $this->discover((int) $id);
            } catch (Throwable $exception) {
                report($exception);
            } finally {
                GameGuild::query()->whereKey($id)->update(['lifecycle_checked_at' => now()]);
            }
        }
    }

    /**
     * Reject changed unsent consent, choose current successors and leave active-war dissolution waiting.
     *
     * @throws QueryException If current evidence cannot be read or invalidation/audit cannot be persisted.
     * @throws ModelNotFoundException If the locked guild or consent disappears.
     * @throws JsonEncodingException If audit/evidence cannot be serialized.
     * @throws PDOException If local transaction setup/commit fails.
     * @throws Throwable If transaction/model listeners fail.
     */
    private function prepareConsent(GameGuild $guild, GuildLifecycleOperation $intent,
        GuildLifecycleSnapshotData $source): bool
    {
        if (! $this->sourceMatches($intent, $source)) {
            $this->invalidate($guild, $intent);

            return false;
        }
        if ($intent->action === 'dissolve' && $source->ownsGuildHouse) {
            $this->invalidate($guild, $intent, 'guild_house_owned');

            return false;
        }
        if ($intent->action === 'succession' && ! $this->succession->prepare($guild, $intent, $source)) {
            return false;
        }
        if (! $this->candidateMatches($intent->fresh(), $source)) {
            $this->invalidate($guild, $intent, 'character_ineligible');

            return false;
        }

        return ! $this->awaitingWar($intent, $source);
    }

    /** Never replace an issued command or treat a future scheduled time as immediately due. */
    private function pending(GuildLifecycleOperation $intent): bool
    {
        return in_array($intent->state, ['waiting', 'attention'], true) && ! $intent->due_at?->isFuture()
            && $intent->bridge_operation_id === null;
    }

    /** Bind automatic authorization to the exact observed source ban and original source owner. */
    private function sourceMatches(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): bool
    {
        return $source->owner === $intent->expected_owner && ($intent->mode !== 'system'
            || $source->permanentBan === ($intent->evidence['ban'] ?? null));
    }

    /** A conclusive loss of membership/eligibility ends unsent voluntary consent, rather than locking it forever. */
    private function candidateMatches(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): bool
    {
        if ($intent->action === 'dissolve') {
            return true;
        }
        $target = $intent->target_id === null ? null : $source->member($intent->target_id);

        return $target !== null && $target['eligible'] && $target['id'] !== $source->owner
            && ($intent->mode === 'admin' || $target['role'] === 2);
    }

    /** @throws QueryException If the waiting reason cannot be saved. */
    private function awaitingWar(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): bool
    {
        if ($intent->action !== 'dissolve' || ! $source->activeWar) {
            return false;
        }
        $intent->update(['result_code' => 'active_war', 'updated_at' => now()]);

        return true;
    }

    /**
     * A conclusive source identity change invalidates only unsent consent, not a command with an unknown result.
     *
     * @throws QueryException If state/audit persistence fails.
     * @throws Throwable If model/transaction listeners fail.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    private function invalidate(GameGuild $guild, GuildLifecycleOperation $intent,
        string $code = 'guild_changed'): void
    {
        $this->database->connection('app')->transaction(function () use ($guild, $intent, $code): void {
            GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $current = GuildLifecycleOperation::query()->lockForUpdate()->findOrFail($intent->id);
            if (in_array($current->state, ['waiting', 'attention'], true) && $current->bridge_operation_id === null) {
                $current->update(['state' => 'rejected', 'result_code' => $code, 'active_guild_id' => null]);
                $this->intents->audit($guild, $current, 'invalidated');
            }
        }, 3);
    }
}
