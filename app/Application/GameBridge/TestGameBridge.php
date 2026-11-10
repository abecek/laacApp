<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Explicit diagnostic writes only to the bridge journals, never to game business tables.
 * The coordinator depends on authorization, transport and reconciliation plus their specific failure contracts.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class TestGameBridge
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameDriverConfiguration $configuration,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Start an end-to-end test; reuse an unfinished test to avoid duplicate clicks creating more commands.
     *
     * @throws AuthorizationException If the current admin lacks privileged diagnostic access.
     * @throws GameBridgeException If the bridge or its diagnostic Lua handler is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws QueryException If reading or persisting the diagnostic intent fails.
     * @throws ModelNotFoundException If reconciliation loses its durable diagnostic intent.
     * @throws Throwable If an intent or reconciliation diagnostic model-event listener fails.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") ULID factory; no global service state is accessed.
     */
    public function start(): string
    {
        $this->authorize();
        $this->bridge->requireOperation('bridge.ping.v1');
        $operation = GameBridgeOperation::query()->where($this->scope())->where('operation', 'bridge.ping.v1')
            ->whereNull('finalized_at')->where('expires_at', '>', time())->first();
        if ($operation === null) {
            $operation = GameBridgeOperation::query()->create([
                ...$this->scope(), 'id' => (string) Str::ulid(), 'operation' => 'bridge.ping.v1',
                'payload' => '{}', 'payload_hash' => hash('sha256', '{}'), 'expires_at' => time() + 30,
            ]);
        }
        $this->reconcile->run($operation);

        return $operation->id;
    }

    /**
     * Poll the exact scoped diagnostic; a timeout is not proof that the source never processed it.
     *
     * @return array{state: string, description: string}
     *
     * @throws AuthorizationException If a forged or stale Livewire request lacks diagnostic access.
     * @throws ModelNotFoundException If the ID is not an existing diagnostic for the active source scope.
     * @throws QueryException If the intent or acknowledgement cannot be persisted/read.
     * @throws Throwable If a reconciliation diagnostic model-event listener fails.
     */
    public function result(string $id): array
    {
        $this->authorize();
        $operation = GameBridgeOperation::query()->where($this->scope())->where('operation', 'bridge.ping.v1')
            ->findOrFail($id);
        $this->reconcile->run($operation);
        $operation->refresh();
        if ($operation->finalized_at !== null && $operation->state === 'applied') {
            return ['state' => 'success',
                'description' => 'TFS bridge test passed: command delivered, Lua acknowledged, result received.'];
        }
        if ($operation->state === 'rejected' || $operation->expires_at <= time()) {
            return ['state' => 'timeout', 'description' => 'No timely TFS acknowledgement. Check Lua, '
                .'SQL installation and logs. The diagnostic remains in Game Bridge Operations for reconciliation.'];
        }

        return ['state' => 'pending', 'description' => 'Waiting for TFS Lua acknowledgement (up to 30 seconds).'];
    }

    /**
     * @throws AuthorizationException If status access or current super-admin authority has been revoked.
     * @throws QueryException If resolving the current admin's identity, roles or permissions fails.
     */
    private function authorize(): void
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::SystemStatusView)
            || ! $this->permissions->currentAdminUser()?->isSuperAdmin()) {
            throw new AuthorizationException;
        }
    }

    /** @return array{server_key: string, driver_key: string, driver_profile: string} */
    private function scope(): array
    {
        return ['server_key' => $this->configuration->serverKey(),
            'driver_key' => $this->configuration->activeDriverKey(),
            'driver_profile' => $this->configuration->profile()];
    }
}
