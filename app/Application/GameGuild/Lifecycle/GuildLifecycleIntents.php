<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameGuild\Data\GuildLifecycleIntentData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class GuildLifecycleIntents
{
    public function __construct(
        private DatabaseManager $database,
        private GuildLifecycleGuard $guard,
        private GuildConfiguration $configuration,
        private GameBridgeConnection $bridge,
        private RecordGuildActivity $activity,
    ) {}

    /**
     * Serialize guild-wide intent creation and keep automatic ban-event identity stable across repeated scans.
     *
     * @throws ModelNotFoundException If the guild disappeared.
     * @throws GuildActionRejectedException If a conflicting operation owns the guild or lifecycle writes are disabled.
     * @throws QueryException If intent/audit persistence fails.
     * @throws JsonEncodingException If evidence cannot be serialized.
     * @throws InvalidArgumentException If the deletion delay is invalid.
     * @throws PDOException If transaction setup or commit fails.
     * @throws Throwable If model/transaction listeners fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GameBridgeException If the bridge is disabled, incompatible or unavailable.
     */
    public function create(GameGuild $guild, GuildLifecycleIntentData $intent): GuildLifecycleOperation
    {
        if (! $this->configuration->enabled('lifecycle_enabled')) {
            throw new GuildActionRejectedException('Guild lifecycle operations are disabled.');
        }
        $operation = $intent->mode === 'admin' ? 'guild.lifecycle.admin.v1'
            : ($intent->action === 'dissolve' ? 'guild.dissolve.v1' : 'guild.leadership.v1');
        $protocol = $this->configuration->bridgeOperation($operation);
        if ($intent->mode !== 'system') {
            $this->bridge->requireOperation($protocol);
        }

        return $this->database->connection('app')->transaction(function () use ($guild, $intent, $protocol) {
            $current = GameGuild::query()->where($this->configuration->scope())
                ->lockForUpdate()->findOrFail($guild->id);
            if ($intent->eventKey !== null) {
                $existing = GuildLifecycleOperation::query()->where('event_key', $intent->eventKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }
            $this->guard->mutable($current);
            $this->guard->idle($current);
            $operation = GuildLifecycleOperation::query()->create(['guild_id' => $current->id,
                'state' => 'waiting',
                'active_guild_id' => $current->id, 'action' => $intent->action, 'mode' => $intent->mode,
                'expected_owner' => $current->leader_id, 'target_id' => $intent->targetId,
                'user_id' => $intent->userId, 'admin_id' => $intent->adminId, 'reason' => $intent->reason,
                'event_key' => $intent->eventKey, 'evidence' => [...$intent->evidence, 'protocol' => $protocol],
                'due_at' => $intent->action === 'dissolve'
                    ? now()->addHours($this->configuration->number('deletion_delay_hours', 1, 8760)) : now()]);
            $this->audit($current, $operation, 'requested');

            return $operation;
        }, 3);
    }

    /**
     * Emit lifecycle snapshots through the existing private operation journal; caller owns its transaction.
     *
     * @throws QueryException If audit persistence fails.
     * @throws JsonEncodingException If audit metadata cannot be serialized.
     * @throws Throwable If an audit model listener fails.
     */
    public function audit(GameGuild $guild, GuildLifecycleOperation $operation, string $transition): void
    {
        GuildOperation::query()->create([...$this->configuration->scope(), 'guild_id' => $guild->id,
            'user_id' => $operation->user_id, 'admin_id' => $operation->admin_id,
            'operation_key' => (string) Str::ulid(), 'action' => 'guild_'.$operation->action.'_'.$transition,
            'state' => 'confirmed', 'payload' => ['lifecycle_id' => $operation->id,
                'mode' => $operation->mode, 'owner' => $operation->expected_owner,
                'target' => $operation->target_id, 'reason' => $operation->reason,
                'state' => $operation->state, 'result_code' => $operation->result_code,
                'bridge_id' => $operation->bridge_operation_id, 'due_at' => $operation->due_at?->toIso8601String()]]);
        $this->activity->lifecycle($guild, $operation, $transition);
    }
}
