<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBan\GameBanTargets;
use App\Application\GameBan\ResolveGameBanSource;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\AdminUser;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterKickOperation;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class RequestGameCharacterKick
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameBridgeConnection $bridge,
        private GameBanConfiguration $configuration,
        private GameBanTargets $targets,
        private RateLimiter $limiter,
        private DatabaseManager $database,
        private ReconcileGameBridgeOperation $reconcile,
        private ResolveGameBanSource $source,
    ) {}

    /**
     * Queue an explicit, short-lived, permission-checked kick without teleport or any ban mutation.
     *
     * @throws GameBridgeException If disabled, unauthorized, throttled, protected, incompatible or already pending.
     * @throws GameDriverOperationException If the active profile cannot initialize.
     * @throws GameBanConflictException|GameBanSourceFailureException If a global source identity is unavailable.
     * @throws ModelNotFoundException If the selected user or character disappeared.
     * @throws JsonException If immutable command evidence cannot be encoded.
     * @throws QueryException|PDOException If the intent cannot be recorded.
     * @throws Throwable If framework transaction/model or cache extensions fail.
     */
    public function request(AdminUser $actor, ?User $owner, GameCharacter $target, string $reason): GameBridgeOperation
    {
        return $this->queue($actor, $owner, $target, $reason, AdminPermissionKey::GameCharactersKick);
    }

    /** Enforce a confirmed name strike through the same audited kick operation. */
    public function requestForNameStrike(
        AdminUser $actor,
        User $owner,
        GameCharacter $target,
    ): GameBridgeOperation {
        return $this->queue(
            $actor,
            $owner,
            $target,
            'Character name strike',
            AdminPermissionKey::GameCharactersRequireRename,
        );
    }

    /** Share character protection, deduplication and source receipt handling. */
    private function queue(
        AdminUser $actor,
        ?User $owner,
        GameCharacter $target,
        string $reason,
        AdminPermissionKey $permission,
    ): GameBridgeOperation {
        $this->authorize($actor, trim($reason), $permission);
        $this->assertCharacter($target);
        $this->bridge->requireOperation('character.kick.v1');
        // Global moderation also covers imported accounts with no LAAC owner. Verify their identity at the source.
        $sourceIdentity = $owner === null
            ? $this->source->identities()->readBanIdentity($target->external_account_id) : null;
        $command = $this->database->connection('app')->transaction(function () use (
            $actor, $owner, $target, $reason, $sourceIdentity,
        ) {
            $user = $owner === null ? null : User::query()->lockForUpdate()->findOrFail($owner->id);
            $character = GameCharacter::query()->lockForUpdate()->findOrFail($target->id);
            $this->assertCharacter($character);
            $scope = $this->configuration->scope();
            $identity = $this->identity($user, $character, $sourceIdentity);
            $userId = $user->id ?? UserGameAccountLink::query()->where($scope)
                ->where('external_account_id', $character->external_account_id)
                ->where('status', GameAccountLinkStatus::Active)->value('user_id');
            if (GameCharacterKickOperation::query()->where('active_character_id', $character->id)->exists()) {
                throw new GameBridgeException(
                    'A previous kick still requires confirmation. Check its bridge operation.');
            }
            $payload = json_encode(['account_id' => $character->external_account_id,
                'character_id' => $character->external_character_id,
                'name_hash' => hash('sha256', strtolower(trim($identity->nickname))),
                'email_hash' => hash('sha256', strtolower(trim($identity->email))),
                'character_name_hash' => hash('sha256', mb_strtolower(trim($character->name)))], JSON_THROW_ON_ERROR);
            $command = GameBridgeOperation::query()->create([...$scope, 'id' => (string) Str::ulid(),
                'user_id' => $userId, 'operation' => 'character.kick.v1', 'payload' => $payload,
                'payload_hash' => hash('sha256', $payload),
                'expires_at' => time() + max(10, min(60, (int) config('game-bridge.character_kick_ttl_seconds', 30)))]);
            GameCharacterKickOperation::query()->create([...$scope, 'character_id' => $character->id,
                'active_character_id' => $character->id, 'user_id' => $userId, 'admin_user_id' => $actor->id,
                'admin_display_name' => $actor->nickname,
                'external_character_id' => $character->external_character_id,
                'external_account_id' => $character->external_account_id, 'reason' => trim($reason),
                'bridge_operation_id' => $command->id]);

            return $command;
        });
        $this->reconcile->run($command);

        return $command->refresh();
    }

    /** @throws GameBridgeException If a stale or fresh locked target is protected or outside the active scope. */
    private function assertCharacter(GameCharacter $character): void
    {
        $scope = $this->configuration->scope();
        if ($character->only(array_keys($scope)) !== $scope || $character->privileged
            || $character->source_missing_at !== null) {
            throw new GameBridgeException('This character is protected or unavailable in the active game profile.');
        }
    }

    /**
     * Per-user controls retain their owner boundary; global moderation uses a freshly verified engine account.
     *
     * @throws GameBridgeException If ownership changed or the source identity no longer matches the locked character.
     * @throws QueryException If the selected owner's active link cannot be read.
     */
    private function identity(?User $owner, GameCharacter $character, ?GameBanIdentity $sourceIdentity): GameBanIdentity
    {
        if ($owner === null) {
            if ($sourceIdentity?->accountId !== $character->external_account_id) {
                throw new GameBridgeException('The game account identity could not be verified.');
            }

            return $sourceIdentity;
        }
        if ($this->targets->link($owner)?->external_account_id !== $character->external_account_id) {
            throw new GameBridgeException('This character no longer belongs to the selected public user.');
        }

        return $this->targets->identity($owner, $character->external_account_id);
    }

    /**
     * Rate-limit even super administrators; no implicit override of protected source groups exists.
     *
     * @throws GameBridgeException If the actor, reason or configuration forbids this operation.
     * @throws QueryException If permissions cannot be read.
     * @throws Throwable If the configured cache store cannot check the rate limit.
     */
    private function authorize(AdminUser $actor, string $reason, AdminPermissionKey $permission): void
    {
        if (config('game-bridge.character_kick_enabled') !== true
            || ! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($actor, $permission)) {
            throw new GameBridgeException('Character kick is disabled or not permitted.');
        }
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new GameBridgeException('Enter a reason between 1 and 255 characters.');
        }
        $key = 'admin-character-kick:'.$actor->id;
        $maximum = max(1, min(60, (int) config('game-bridge.character_kick_requests_per_minute', 10)));
        if ($this->limiter->tooManyAttempts($key, $maximum)) {
            throw new GameBridgeException('Too many kick requests. Try again in a minute.');
        }
        $this->limiter->hit($key, 60);
    }
}
