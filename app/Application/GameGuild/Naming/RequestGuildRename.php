<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Naming;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;

/**
 * @SuppressWarnings("PHPMD.StaticAccess") ULID factory.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates guild policy, journaling and bridge delivery.
 */
final readonly class RequestGuildRename
{
    public const OPERATION = 'guild.rename.v1';

    public function __construct(
        private GuildConfiguration $configuration,
        private GuildNameValidator $names,
        private VerifyGuildOfficer $officers,
        private GuildLifecycleGuard $lifecycle,
        private GuildActionLimiter $limiter,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
    ) {}

    /** Check the domain feature switches before rendering controls or creating write intent. */
    public function isEnabled(?GameGuild $guild = null): bool
    {
        return $this->configuration->enabled('enabled')
            && $this->configuration->enabled('management_enabled')
            && $this->configuration->usesRuntime()
            && ($this->configuration->enabled('rename_enabled') || $guild?->name_hold_operation_id !== null);
    }

    /** Reserve one rename per guild until the authoritative runtime receipt is finalized. */
    public function request(User $actor, GameGuild $guild, string $name): GameBridgeOperation
    {
        if (! $this->isEnabled($guild) || $this->officers->role($actor, $guild) !== 'leader') {
            throw new GuildActionRejectedException('Only the current leader can rename an available guild.');
        }
        $this->limiter->management($actor);
        $name = $this->names->validate($name);
        $this->bridge->requireOperation(self::OPERATION);

        $command = $this->database->connection('app')->transaction(function () use ($actor, $guild, $name) {
            $scope = $this->configuration->scope();
            $current = GameGuild::query()->where($scope)->lockForUpdate()->findOrFail($guild->id);
            $this->lifecycle->mutable($current, 'rename');
            if ($current->leader_id !== $guild->leader_id || $current->source_created_at !== $guild->source_created_at
                || $current->name === $name) {
                throw new GuildActionRejectedException('Guild identity changed or the name is already in use.');
            }
            $this->assertCooldown($current);
            $payload = json_encode([
                'guild_id' => $current->external_id,
                'guild_created' => $current->source_created_at,
                'leader_id' => $current->leader_id,
                'name' => $name,
                'previous_name' => $current->name,
                'name_hold_id' => $current->name_hold_operation_id,
            ], JSON_THROW_ON_ERROR);
            $command = GameBridgeOperation::query()->create([
                ...$scope,
                'id' => (string) Str::ulid(),
                'user_id' => $actor->id,
                'operation' => self::OPERATION,
                'payload' => $payload,
                'payload_hash' => hash('sha256', $payload),
                'expires_at' => time() + 120,
            ]);
            $current->operations()->create([
                ...$scope,
                'user_id' => $actor->id,
                'operation_key' => $command->id,
                'action' => 'rename',
                'state' => 'prepared',
                'payload' => ['name' => $name, 'bridge_id' => $command->id],
            ]);

            return $command;
        });
        $this->reconcile->run($command);

        return $command->refresh();
    }

    /** Limit successful voluntary renames and reject parallel commands under the guild row lock. */
    private function assertCooldown(GameGuild $guild): void
    {
        $renames = $guild->operations()->where('action', 'rename');
        if ((clone $renames)->where('state', 'prepared')->exists()) {
            throw new GuildActionRejectedException('A guild rename is already awaiting confirmation.');
        }
        if ($guild->name_hold_operation_id !== null) {
            return;
        }
        $previous = $renames->where('state', 'confirmed')->latest('updated_at')->first();
        if ($previous instanceof GuildOperation) {
            $days = $this->configuration->number('rename_cooldown_days', 1, 365);
            $availableAt = $previous->updated_at->copy()->addDays($days)->utc();
            if ($availableAt->isFuture()) {
                throw new GuildActionRejectedException(
                    'The next guild rename is available at '.$availableAt->format('Y-m-d H:i:s').' (UTC).',
                );
            }
        }
    }
}
