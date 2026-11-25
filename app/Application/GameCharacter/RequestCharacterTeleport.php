<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\AdminUser;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Support\Str;

final readonly class RequestCharacterTeleport
{
    public const OPERATION = 'character.teleport.temple.v1';

    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameBanConfiguration $game,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    public function isEnabled(): bool
    {
        return config('game-bridge.character_teleport_enabled') === true
            && filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL);
    }

    /**
     * Authorize the scoped character action and send an immutable command to the game dispatcher.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") ULID factory.
     */
    public function request(AdminUser $actor, ?User $owner, GameCharacter $record): GameBridgeOperation
    {
        if (! $this->isEnabled()
            || ! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameCharactersTeleport)) {
            throw new GameBridgeException('Character teleport is disabled or not permitted.');
        }

        $scope = $this->game->scope();
        $character = GameCharacter::query()->where($scope)->findOrFail($record->getKey());
        if ($character->privileged || $character->source_missing_at !== null || $character->deletion_pending
            || ($owner !== null && ! $owner->gameAccountLinks()->where($scope)
                ->where('status', GameAccountLinkStatus::Active->value)
                ->where('external_account_id', $character->external_account_id)->exists())) {
            throw new GameBridgeException('This character is protected, unavailable, or outside the selected account.');
        }

        $this->bridge->requireOperation(self::OPERATION);
        $payload = json_encode([
            'account_id' => $character->external_account_id,
            'character_id' => $character->external_character_id,
            'character_name_hash' => hash('sha256', mb_strtolower(trim($character->name))),
            'admin_id' => $actor->getKey(),
        ], JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([
            ...$scope,
            'id' => (string) Str::ulid(),
            'user_id' => $owner?->id,
            'operation' => self::OPERATION,
            'payload' => $payload,
            'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + 30,
        ]);
        $this->reconcile->run($command);

        return $command->refresh();
    }
}
