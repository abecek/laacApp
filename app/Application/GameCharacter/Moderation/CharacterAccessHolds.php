<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameCharacter\Naming\ValidateCharacterName;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\AdminUser;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\CharacterAccessHold;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Character moderation coordinates local holds and bridge writes.
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel identity and validation factories.
 */
final readonly class CharacterAccessHolds
{
    public const string RESTRICT = 'character.login.restrict.v1';

    public const string RELEASE = 'character.login.release.v1';

    public const string RENAME = 'character.rename.v1';

    public function __construct(
        private AdminPermissionChecker $permissions,
        private GameBanConfiguration $game,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private ValidateCharacterName $names,
        private DatabaseManager $database,
    ) {}

    /** A security report supersedes self-service while support investigates. */
    public function getWebRestriction(User $user): ?string
    {
        return CharacterAccessHold::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->orderByDesc('reason')
            ->value('reason');
    }

    /** Restrict a verified player character and make the owner use the rename route. */
    public function strike(
        AdminUser $admin,
        ?User $owner,
        GameCharacter $target,
        string $playerReason,
        string $auditReason = '',
    ): void {
        $playerReason = trim($playerReason);
        $auditReason = trim($auditReason);
        if ($playerReason === '' || mb_strlen($playerReason) > 1000 || mb_strlen($auditReason) > 1000) {
            throw new GameBridgeException('Enter a player-facing reason of up to 1000 characters.');
        }
        if (config('game-bridge.character_name_strike_enabled') !== true
            || ! $this->permissions->can($admin, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($admin, AdminPermissionKey::GameCharactersRequireRename)) {
            throw new GameBridgeException('Character name moderation is unavailable.');
        }
        $this->bridge->requireOperation(self::RESTRICT);
        $this->bridge->requireOperation(self::RENAME, 'Name strike requires the game bridge rename operation.');
        $character = GameCharacter::query()->where($this->game->scope())->findOrFail($target->id);
        $verified = $this->getOwner($character);
        if ($verified === null || ! $this->isStrikeTargetEligible($character, $owner, $verified)) {
            throw new GameBridgeException('The character or its verified owner is unavailable.');
        }
        $this->restrict($verified, $character, $playerReason, $auditReason, $admin->id);
    }

    /** Start a durable hold once per reason and active character. */
    private function restrict(
        User $owner,
        GameCharacter $character,
        string $playerReason,
        string $audit,
        int $admin,
    ): void {
        $command = $this->database->connection('app')->transaction(function () use (
            $owner, $character, $playerReason, $audit, $admin,
        ): ?GameBridgeOperation {
            $user = User::query()->lockForUpdate()->findOrFail($owner->id);
            $hold = CharacterAccessHold::query()->firstOrCreate([
                'character_id' => $character->id,
                'reason' => 'name_strike',
                'active' => true,
            ], [
                'id' => (string) Str::ulid(),
                'user_id' => $user->id,
                'admin_id' => $admin,
                'audit_reason' => $audit,
                'player_reason' => $playerReason,
            ]);
            if ($hold->user_id !== $user->id || $hold->pending_command_id !== null
                || $hold->source_restricted_at !== null) {
                return null;
            }

            return $this->queue($hold, self::RESTRICT, [
                'message' => 'Change this character name in the Account Maker before logging in.',
                'kick_on_restriction' => config('game-bridge.kick_on_name_strike') === true,
            ]);
        });
        if ($command !== null) {
            $this->reconcile->run($command);
        }
    }

    /** Ask the dispatcher to rename an offline character and atomically lift only its name strike. */
    public function rename(User $owner, string $holdId, string $name): GameBridgeOperation
    {
        if ($this->getWebRestriction($owner) !== 'name_strike') {
            throw new GameBridgeException('A character name change is unavailable.');
        }
        $name = $this->names->validate($name);

        return $this->change($owner, $holdId, 'name_strike', self::RENAME, ['name' => $name]);
    }

    /** Keep the source account identity captured at the time of the verified report. */
    public function restrictAccount(User $owner, string $reportKey, string $audit): void
    {
        $connection = $this->database->connection('app');
        $command = $connection->transaction(function () use ($owner, $reportKey, $audit, $connection) {
            $user = User::query()->lockForUpdate()->findOrFail($owner->id);
            $scope = $this->game->scope();
            $account = $user->gameAccountLinks()->where($scope)->where('status', GameAccountLinkStatus::Active->value)
                ->value('external_account_id');
            if ($account !== null && ! $this->bridge->supports([self::RESTRICT, self::RELEASE])) {
                return null;
            }
            if ($connection->table('login_security_reports')->insertOrIgnore([
                'report_key' => $reportKey,
                'user_id' => $user->id,
                'created_at' => now(),
            ]) === 0) {
                return null;
            }
            $hold = CharacterAccessHold::query()->firstOrCreate([
                'user_id' => $user->id,
                'character_id' => null,
                'reason' => 'security_report',
                'active' => true,
            ], [
                'id' => (string) Str::ulid(),
                'account_scope' => $account === null ? null : [...$scope, 'account_id' => (string) $account],
                'audit_reason' => $audit,
            ]);
            if ($hold->account_scope === null || $hold->pending_command_id !== null
                || $hold->source_restricted_at !== null) {
                return null;
            }

            return $this->queue($hold, self::RESTRICT, [
                'message' => 'This account is restricted. Contact support in the Account Maker.',
            ]);
        });
        if ($command !== null) {
            $this->reconcile->run($command);
        }
    }

    /** A game-scoped security hold must also be released by TFS. */
    public function securityReleaseRequiresBridge(User $owner): bool
    {
        return CharacterAccessHold::query()
            ->where('user_id', $owner->id)
            ->where('reason', 'security_report')
            ->where('active', true)
            ->whereNotNull('account_scope')
            ->exists();
    }

    /** Release the account block by its original source identity and retain the reviewing administrator. */
    public function releaseSecurity(AdminUser $admin, User $owner): void
    {
        if (! $this->permissions->can($admin, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($admin, AdminPermissionKey::PublicUsersStatusSuspend)) {
            throw new GameBridgeException('Account security hold review is not permitted.');
        }
        $command = $this->database->connection('app')->transaction(function () use ($owner, $admin) {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $hold = CharacterAccessHold::query()->where('user_id', $owner->id)
                ->where('reason', 'security_report')->where('active', true)->lockForUpdate()->firstOrFail();
            if ($hold->pending_command_id !== null) {
                throw new GameBridgeException('The game is still processing this restriction.');
            }
            if ($hold->account_scope === null) {
                $hold->update(['active' => null, 'admin_id' => $admin->id]);

                return null;
            }
            $this->bridge->requireOperation(self::RELEASE);

            return $this->queue($hold, self::RELEASE, ['admin_id' => $admin->id]);
        });
        if ($command !== null) {
            $this->reconcile->run($command);
        }
    }

    /** Bind a command to the locked hold before delivering it. */
    private function change(User $owner, string $holdId, string $reason, string $operation, array $data): GameBridgeOperation
    {
        $this->bridge->requireOperation($operation);
        $command = $this->database->connection('app')->transaction(function () use (
            $owner, $holdId, $reason, $operation, $data,
        ): GameBridgeOperation {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $hold = CharacterAccessHold::query()->where('user_id', $owner->id)
                ->where('reason', $reason)->where('active', true)->lockForUpdate()->findOrFail($holdId);
            if ($hold->pending_command_id !== null) {
                throw new GameBridgeException('The game is still processing this restriction.');
            }
            if ($operation === self::RENAME && ($hold->source_restricted_at === null
                || $this->getWebRestriction($owner) !== 'name_strike')) {
                throw new GameBridgeException('The game has not confirmed the character restriction.');
            }

            return $this->queue($hold, $operation, $data);
        });
        $this->reconcile->run($command);

        return $command->refresh();
    }

    /** Each immutable envelope carries the source identity and the restriction it may modify. */
    private function queue(CharacterAccessHold $hold, string $operation, array $data): GameBridgeOperation
    {
        $character = $hold->character;
        $scope = $this->game->scope();
        $identity = $hold->account_scope ?? $character?->only(['external_account_id', ...array_keys($scope)]) ?? [];
        $accountId = $identity['account_id'] ?? $identity['external_account_id'] ?? null;
        if (! is_string($accountId) || array_intersect_key($identity, $scope) != $scope) {
            throw new GameBridgeException('The restriction belongs to a different game profile.');
        }
        $payload = json_encode([
            ...$data,
            'account_id' => $accountId,
            'character_id' => $character?->external_character_id,
            'old_name' => $character?->name,
            'restriction_id' => $hold->id,
            'reason' => $hold->reason,
        ], JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([
            ...$this->game->scope(),
            'id' => (string) Str::ulid(),
            'user_id' => $hold->user_id,
            'operation' => $operation,
            'payload' => $payload,
            'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + 120,
        ]);
        $hold->update(['pending_command_id' => $command->id]);

        return $command;
    }

    /** Check projected character lifecycle, owner context and the audit reason. */
    private function isStrikeTargetEligible(GameCharacter $character, ?User $owner, User $verified): bool
    {
        return ($owner === null || $owner->id === $verified->id) && ! $character->privileged
            && $character->source_missing_at === null && ! $character->deletion_pending;
    }

    /** Find the owner from its active scoped game link without accepting an external ID from the UI. */
    private function getOwner(GameCharacter $character): ?User
    {
        return User::query()->whereHas('gameAccountLinks', fn ($links) => $links->where($this->game->scope())
            ->where('external_account_id', $character->external_account_id)
            ->where('status', GameAccountLinkStatus::Active->value))->first();
    }
}
