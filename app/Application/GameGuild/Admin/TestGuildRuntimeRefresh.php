<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Admin;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class TestGuildRuntimeRefresh
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GuildConfiguration $configuration,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
    ) {}

    /**
     * Queue an explicit read-side engine refresh, never a membership SQL write or an offline-guard bypass.
     *
     * @throws AuthorizationException If privileged guild diagnostic access is absent.
     * @throws ModelNotFoundException If the scoped guild disappears or is archived.
     * @throws GameBridgeException If the handler is unavailable or the diagnostic rate limit was reached.
     * @throws GameDriverOperationException If the active driver cannot initialize.
     * @throws QueryException If the guild or durable command cannot be read or written.
     * @throws JsonException If the immutable diagnostic payload cannot be encoded.
     * @throws PDOException If transaction setup/commit/rollback fails.
     * @throws Throwable If cache, transaction lifecycle or model-event extensions fail.
     */
    public function start(int $guildId): string
    {
        $adminId = $this->authorize();
        $this->bridge->requireOperation('guild.refresh.v1');
        $key = 'guild-runtime-test:'.$adminId;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new GameBridgeException('Too many guild refresh requests. Try again in a minute.');
        }
        RateLimiter::hit($key, 60);
        $command = $this->database->connection('app')->transaction(function () use ($guildId, $adminId) {
            $guild = $this->guild($guildId)->lockForUpdate()->firstOrFail();
            $payload = json_encode(['guild_id' => $guild->external_id,
                'guild_created' => (string) $guild->source_created_at, 'admin_id' => (string) $adminId],
                JSON_THROW_ON_ERROR);
            $existing = GameBridgeOperation::query()->where($this->configuration->scope())
                ->where('operation', 'guild.refresh.v1')->where('payload_hash', hash('sha256', $payload))
                ->whereNull('finalized_at')->first();
            if ($existing !== null) {
                return $existing;
            }

            return GameBridgeOperation::query()->create([...$this->configuration->scope(),
                'id' => (string) Str::ulid(), 'operation' => 'guild.refresh.v1', 'payload' => $payload,
                'payload_hash' => hash('sha256', $payload), 'expires_at' => time() + 30]);
        });
        $this->reconcile->run($command);

        return $command->id;
    }

    /**
     * Poll only the current administrator's matching guild incarnation; rendering never probes TFS.
     *
     * @return array{state: string, description: string}
     *
     * @throws AuthorizationException If current diagnostic permissions have been revoked.
     * @throws ModelNotFoundException If the guild/command is foreign, unavailable or from another incarnation.
     * @throws QueryException If diagnostic evidence cannot be read or persisted.
     * @throws JsonException If the immutable command payload is malformed.
     * @throws Throwable If reconciliation diagnostics or model-event extensions fail.
     */
    public function result(int $guildId, string $commandId): array
    {
        $adminId = $this->authorize();
        $guild = $this->guild($guildId)->firstOrFail();
        $command = GameBridgeOperation::query()->where($this->configuration->scope())
            ->where('operation', 'guild.refresh.v1')->findOrFail($commandId);
        $payload = json_decode($command->payload, true, 512, JSON_THROW_ON_ERROR);
        if ($payload !== ['guild_id' => $guild->external_id,
            'guild_created' => (string) $guild->source_created_at, 'admin_id' => (string) $adminId]) {
            throw (new ModelNotFoundException)->setModel(GameBridgeOperation::class, [$commandId]);
        }
        $this->reconcile->run($command);
        $command->refresh();
        if ($command->finalized_at !== null) {
            return ['state' => $command->state === 'applied' ? 'success' : 'error',
                'description' => $command->state === 'applied'
                    ? 'TFS confirmed the guild runtime refresh. No membership SQL was changed.'
                    : 'TFS rejected the guild refresh: '.$command->result_code.'.'];
        }

        return $command->expires_at <= time()
            ? ['state' => 'timeout', 'description' => 'No timely confirmation. Check Game Bridge Operations; '
                .'the original command remains available for reconciliation.']
            : ['state' => 'pending', 'description' => 'Waiting for TFS to refresh the guild (up to 30 seconds).'];
    }

    /**
     * Select only an active guild incarnation in the currently configured source scope.
     *
     * @return Builder<GameGuild>
     */
    private function guild(int $id): Builder
    {
        return GameGuild::query()->where($this->configuration->scope())->whereKey($id)
            ->whereNull('source_missing_at')->whereNull('deleted_at');
    }

    /**
     * @throws AuthorizationException If the actor is not a super administrator with guild view/manage access.
     * @throws QueryException If the current administrator's permissions cannot be read.
     */
    private function authorize(): int
    {
        $actor = $this->permissions->currentAdminUser();
        if ($actor === null || ! $actor->isSuperAdmin()
            || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsManage)) {
            throw new AuthorizationException;
        }

        return $actor->id;
    }
}
