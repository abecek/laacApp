<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PublishGuildLifecycleCommand
{
    public function __construct(
        private DatabaseManager $database,
        private GameBridgeConnection $bridge,
        private GuildCharacterReservations $reservations,
        private GuildLifecycleGuard $guard,
        private GuildLifecycleIntents $intents,
        private ReconcileGameBridgeOperation $reconcile,
        private GuildConfiguration $configuration,
        private VerifyGuildLifecycleAuthority $authority,
    ) {}

    /**
     * Reserve the guild and all affected source identities before delivering an immutable command.
     *
     * @throws GuildActionRejectedException If source identity or other business operations changed.
     * @throws GameBridgeException If no fresh compatible consumer exists.
     * @throws ModelNotFoundException If local state disappeared.
     * @throws QueryException If reservations, audit or intent persistence fails.
     * @throws JsonException If the immutable payload cannot be encoded.
     * @throws JsonEncodingException If audit metadata cannot be encoded.
     * @throws PDOException If the transaction fails.
     * @throws Throwable If transaction/model/reconciliation diagnostic extensions fail.
     * @throws AuthorizationException If current actor authority is absent or revoked.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     */
    public function run(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source): void
    {
        // Only a consumer with war receipts may dissolve a participant; existing in-flight guards still apply.
        if ($intent->action === 'dissolve' && GuildWarAgreement::query()->whereNotNull('active_pair')
            ->whereIn('state', ['start_pending', 'active', 'end_pending'])
            ->where(fn ($query) => $query->where('guild_one_id', $intent->guild_id)
                ->orWhere('guild_two_id', $intent->guild_id))->exists()) {
            $this->bridge->requireOperation('guild.war.end.v1');
        }
        $operation = $intent->mode === 'admin' ? 'guild.lifecycle.admin.v1'
            : ($intent->action === 'dissolve' ? 'guild.dissolve.v1' : 'guild.leadership.v1');
        $operation = $intent->evidence['protocol'] ?? $this->configuration->bridgeOperation($operation);
        $this->bridge->requireOperation($operation);
        $command = $this->database->connection('app')->transaction(function () use ($intent, $source, $operation) {
            $guild = GameGuild::query()->where($this->configuration->scope())->lockForUpdate()
                ->findOrFail($intent->guild_id);
            $current = GuildLifecycleOperation::query()->lockForUpdate()->findOrFail($intent->id);
            if (! $this->pending($current, $guild)) {
                return null;
            }
            $this->assertSource($current, $guild, $source);
            $this->guard->idle($guild);
            $this->authority->check($current, $source);
            $payload = $this->payload($current, $guild, $source);
            $command = GameBridgeOperation::query()->create([...$this->configuration->scope(),
                'id' => (string) Str::ulid(), 'user_id' => $current->user_id, 'operation' => $operation,
                'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
                'expires_at' => time() + max(30, min(600, (int) config('game-bridge.command_ttl_seconds', 120)))]);
            $this->reserve($current, $source, $command);
            $current->update(['state' => 'processing', 'bridge_operation_id' => $command->id]);
            $this->intents->audit($guild, $current, 'dispatched');

            return $command;
        }, 3);
        if ($command !== null) {
            $this->reconcile->run($command);
        }
    }

    /** The locked intent owns this guild and has not issued a command yet. */
    private function pending(GuildLifecycleOperation $intent, GameGuild $guild): bool
    {
        return $intent->state === 'waiting' && $intent->bridge_operation_id === null
            && $intent->active_guild_id === $guild->id && ! $intent->due_at?->isFuture();
    }

    /** @throws GuildActionRejectedException If the observed source no longer matches the reserved incarnation. */
    private function assertSource(GuildLifecycleOperation $intent, GameGuild $guild,
        GuildLifecycleSnapshotData $source): void
    {
        if ($guild->deleted_at !== null || $guild->source_missing_at !== null
            || $guild->leader_id !== $intent->expected_owner || $source->owner !== $intent->expected_owner) {
            throw new GuildActionRejectedException('The guild identity or leadership changed.');
        }
    }

    /**
     * Freeze source IDs/ranks and the exact ban/candidate evidence; no arbitrary source statements enter the envelope.
     *
     * @throws GuildActionRejectedException If a required participant is unavailable.
     * @throws JsonException If immutable payload data cannot be encoded.
     */
    private function payload(GuildLifecycleOperation $intent, GameGuild $guild,
        GuildLifecycleSnapshotData $source): string
    {
        $owner = $source->member($source->owner);
        $target = $intent->target_id === null ? null : $source->member($intent->target_id);
        if ($owner === null || ($intent->action !== 'dissolve' && ($target === null || ! $target['eligible']))) {
            throw new GuildActionRejectedException('The selected guild character is unavailable.');
        }

        return json_encode(['mode' => $intent->mode,
            'action' => $intent->action === 'dissolve' ? 'dissolve' : 'transfer',
            'guild_id' => $guild->external_id, 'guild_created' => (string) $guild->source_created_at,
            'guild_owner' => $source->owner, 'owner_account' => $owner['account'], 'target_id' => $target['id'] ?? '0',
            'target_account' => $target['account'] ?? '0', 'target_rank' => $target['rank'] ?? '0',
            'ban' => $intent->mode === 'system' ? ($intent->evidence['ban'] ?? null) : null,
            'candidates' => $intent->mode === 'system' ? ($intent->evidence['candidates'] ?? []) : [],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Source participants may have no local character; lock imported rows before checking deletion and reserving IDs.
     *
     * @throws GuildActionRejectedException If a participant is deleting or reserved by another command.
     * @throws QueryException If local reservations cannot be read/persisted.
     */
    private function reserve(GuildLifecycleOperation $intent, GuildLifecycleSnapshotData $source,
        GameBridgeOperation $command): void
    {
        $affected = $intent->action === 'dissolve' ? $source->members : array_filter([
            $source->member($source->owner), $source->member($intent->target_id ?? ''),
        ]);
        $ids = array_values(array_unique(array_column($affected, 'id')));
        $locals = GameCharacter::query()->where($this->configuration->scope())
            ->whereIn('external_character_id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($locals->contains('deletion_pending', true)) {
            throw new GuildActionRejectedException('The selected guild character is unavailable.');
        }
        foreach ($ids as $id) {
            $identity = new GameCharacter([...$this->configuration->scope(), 'external_character_id' => $id]);
            $this->reservations->acquire($identity, $command->id);
        }
    }
}
