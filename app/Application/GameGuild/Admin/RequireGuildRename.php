<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Admin;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Application\GameGuild\Naming\NotifyGuildLeaderOfNameHold;
use App\Application\GameGuild\Naming\RequestGuildRename;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess") Generate a unique audit operation key.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Combine source confirmation and financial guards.
 */
final readonly class RequireGuildRename
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private GuildConfiguration $configuration,
        private GuildLifecycleGuard $guard,
        private RequestGuildRename $rename,
        private DatabaseManager $database,
        private RecordGuildActivity $activity,
        private NotifyGuildLeaderOfNameHold $leaderMail,
    ) {}

    /**
     * Serialize a moderation hold with other guild operations and retain its audit record.
     *
     * @throws GuildActionRejectedException If moderation is unavailable or a guild operation is pending.
     * @throws InvalidArgumentException If the source scope or application database configuration is invalid.
     * @throws ModelNotFoundException If the source-scoped guild no longer exists.
     * @throws QueryException If guild state, permissions, or notice records cannot be read or persisted.
     * @throws JsonEncodingException If the audit or guild activity payload cannot be encoded.
     * @throws PDOException If the moderation transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function apply(AdminUser $actor, GameGuild $guild, string $playerReason, string $auditReason = ''): void
    {
        $playerReason = trim($playerReason);
        $auditReason = trim($auditReason);
        if ($playerReason === '' || mb_strlen($playerReason) > 1000 || mb_strlen($auditReason) > 1000) {
            throw new GuildActionRejectedException('Enter a player-facing reason of up to 1000 characters.');
        }
        if (! $this->rename->isEnabled() || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsRequireRename)) {
            throw new GuildActionRejectedException('Guild name moderation is unavailable.');
        }
        $this->database->connection('app')->transaction(function () use (
            $actor, $guild, $playerReason, $auditReason,
        ): void {
            $scope = $this->configuration->scope();
            $current = GameGuild::query()->where($scope)->lockForUpdate()->findOrFail($guild->id);
            $this->guard->mutable($current);
            $this->guard->idle($current);
            $this->assertHouseCommandsSettled($current);
            if ($current->operations()->where('action', 'rename')->where('state', 'prepared')->exists()) {
                throw new GuildActionRejectedException('A guild rename is already awaiting confirmation.');
            }
            $audit = $current->operations()->create([
                ...$scope,
                'operation_key' => (string) Str::ulid(),
                'admin_id' => $actor->id,
                'action' => 'require_rename',
                'state' => 'confirmed',
                'reason' => $auditReason === '' ? null : $auditReason,
                'payload' => [
                    'name' => $current->name,
                    'external_guild_id' => $current->external_id,
                    'player_reason' => $playerReason,
                ],
            ]);
            $current->update(['name_hold_operation_id' => $audit->id]);
            $this->activity->nameChangeRequired($current, $audit->id);
            $this->leaderMail->send($current, $playerReason);
        });
    }

    /**
     * Existing source commands must reach a receipt before a hold changes their eligibility.
     *
     * @throws GuildActionRejectedException If a guild house command awaits confirmation.
     * @throws InvalidArgumentException If the source scope is invalid.
     * @throws QueryException If pending guild house operations cannot be checked.
     */
    private function assertHouseCommandsSettled(GameGuild $guild): void
    {
        $houses = GameHouse::query()->where($this->configuration->scope())
            ->whereRaw('COALESCE(source_type, local_type) = ?', ['guild_house'])->select('id');
        $bidderAuctions = HouseAuctionHold::query()->where('external_character_id', $guild->leader_id)
            ->whereNotIn('state', ['rejected', 'released', 'captured'])->select('auction_id');
        $busy = HouseAuction::query()->whereIn('house_id', $houses)->whereNotNull('pending_command_id')
            ->where(function ($query) use ($guild, $bidderAuctions): void {
                $query->where(fn ($seller) => $seller->where('seller_guild_id', $guild->external_id)
                    ->where('seller_guild_birth', $guild->source_created_at))->orWhereIn('id', $bidderAuctions);
            })->exists();
        if ($busy) {
            throw new GuildActionRejectedException('A guild house operation is awaiting game confirmation.');
        }
    }
}
