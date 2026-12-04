<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Admin;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacterKickOperation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ReadAdminCharacterKickResult
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameBanConfiguration $configuration,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Explicitly reconcile one owned intent; stale LAAC online snapshots never imply an offline source result.
     *
     * @return array{state: string, message: string}
     *
     * @throws AuthorizationException If the current administrator lacks view/kick permission.
     * @throws ModelNotFoundException If the ID is not this actor's kick for the active source scope.
     * @throws QueryException If the intent, acknowledgement or diagnostic cannot be read or updated.
     * @throws Throwable If reconciliation diagnostic/model lifecycle extensions fail.
     */
    public function read(string $commandId): array
    {
        $actor = $this->permissions->currentAdminUser();
        if ($actor === null || ! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameCharactersKick)) {
            throw new AuthorizationException;
        }
        $scope = $this->configuration->scope();
        $kick = GameCharacterKickOperation::query()->where($scope)->where('admin_user_id', $actor->id)
            ->where('bridge_operation_id', $commandId)->with('character')->firstOrFail();
        $command = GameBridgeOperation::query()->where($scope)->where('operation', 'character.kick.v1')
            ->findOrFail($commandId);
        $this->reconcile->run($command);
        $kick->refresh();
        $name = $kick->character->name ?? 'The character';
        if ($kick->state === 'pending') {
            return time() <= $command->expires_at + 15
                ? ['state' => 'pending', 'message' => 'Waiting for game confirmation.']
                : ['state' => 'warning', 'message' => $name.': kick not confirmed. Check the bridge journal.'];
        }

        return $this->outcome($name, $kick, $command);
    }

    /**
     * Keep no-op, disconnection and unknown/partial results distinct and avoid displaying raw source diagnostics.
     *
     * @return array{state: string, message: string}
     */
    private function outcome(string $name, GameCharacterKickOperation $kick, GameBridgeOperation $command): array
    {
        if ($kick->state === 'rejected' && $kick->result_code !== 'expired') {
            return ['state' => 'danger',
                'message' => $name.': the game rejected the kick request. Check the bridge journal.'];
        }

        return match ($kick->result_code) {
            'already_offline' => ['state' => 'info', 'message' => $name.' is offline. No kick was needed.'],
            'completed' => ['state' => 'success', 'message' => $name.' was disconnected from the game.'],
            'completed_with_warning' => ['state' => 'warning', 'message' => $name
                .(((int) ($command->result_payload['kicked'] ?? 0)) > 0
                    ? ' was disconnected, but the game reported a warning. Check the bridge journal.'
                    : ': the game could not fully confirm the kick. Check the bridge journal.')],
            'session_changed' => ['state' => 'info', 'message' => $name
                .': the original session is no longer active. No new session was kicked.'],
            'expired' => ['state' => 'warning',
                'message' => $name.': kick request expired; disconnection not confirmed.'],
            default => ['state' => 'warning', 'message' => $name.': kick not confirmed. Check the bridge journal.'],
        };
    }
}
