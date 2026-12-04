<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Membership;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Recruitment\GuildRecruitmentLocks;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildMemberAction;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildMemberOperation;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestGuildMemberChange
{
    public function __construct(
        private AuthorizeGuildMemberChange $authorization,
        private GuildConfiguration $configuration,
        private GuildActionLimiter $limiter,
        private GuildCharacterReservations $reservations,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
        private GuildActorAccess $access,
        private GuildRecruitmentLocks $locks,
    ) {}

    /**
     * Persist consent and reserve the target before source delivery; no uncertain outcome releases that reservation.
     *
     * @throws AuthorizationException If selected character authority or account eligibility no longer qualifies.
     * @throws ModelNotFoundException If the scoped guild, target, membership or rank disappears.
     * @throws GuildActionRejectedException If management/lifecycle or another unresolved operation blocks the target.
     * @throws GameBridgeException If this operation has no fresh compatible consumer.
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws ValidationException If the account exceeds its guild-management request allowance.
     * @throws InvalidArgumentException If the configured allowance is invalid.
     * @throws JsonException If the immutable command cannot be serialized losslessly.
     * @throws JsonEncodingException If the business audit cannot be serialized by Eloquent.
     * @throws QueryException If local intent, reservation or audit persistence fails.
     * @throws PDOException If the intent transaction cannot begin, commit or roll back.
     * @throws Throwable If an intent transaction/model listener or reconciliation diagnostic listener fails.
     */
    public function request(User $user, int $guildId, int $targetId, GuildMemberAction $action, ?int $actorId): void
    {
        $this->access->user($user);
        $this->limiter->management($user);
        $this->bridge->requireOperation($this->configuration->bridgeOperation($action->operation()));
        $operation = $this->database->connection('app')->transaction(function () use (
            $user, $guildId, $targetId, $action, $actorId
        ): GameBridgeOperation {
            $target = GameCharacter::query()->where($this->configuration->scope())->findOrFail($targetId);
            $this->locks->character($this->configuration->scope(), $target->external_character_id, $guildId);
            $guild = GameGuild::query()->where($this->configuration->scope())->whereNull('source_missing_at')
                ->lockForUpdate()->findOrFail($guildId);
            $change = $this->authorization->check($user, $guild, $targetId, $action, $actorId);
            $payload = json_encode(['action' => $action->value, 'guild_id' => $guild->external_id,
                'guild_created' => (string) $guild->source_created_at, 'guild_owner' => $guild->leader_id,
                'character_id' => $change->target->external_character_id,
                'account_id' => $change->target->external_account_id,
                'actor_id' => $change->actor->external_character_id,
                'actor_account' => $change->actor->external_account_id,
                'expected_rank' => (string) $change->membership->data['rank_id']], JSON_THROW_ON_ERROR);
            $operation = GameBridgeOperation::query()->create([...$this->configuration->scope(),
                'id' => (string) Str::ulid(), 'user_id' => $user->id,
                'operation' => $this->configuration->bridgeOperation($action->operation()),
                'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
                'expires_at' => time() + max(30, min(600, (int) config('game-bridge.command_ttl_seconds', 120)))]);
            $this->reservations->acquire($change->target, $operation->id);
            GuildMemberOperation::query()->create(['guild_id' => $guild->id, 'bridge_operation_id' => $operation->id,
                'character_id' => $change->target->external_character_id,
                'actor_character_id' => $change->actor->external_character_id, 'action' => $action->value]);
            GuildOperation::query()->create([...$this->configuration->scope(), 'guild_id' => $guild->id,
                'operation_key' => (string) Str::ulid(), 'user_id' => $user->id,
                'action' => 'guild_member_'.$action->value.'_requested', 'state' => 'prepared',
                'payload' => ['bridge_id' => $operation->id, 'before' => json_decode($payload, true),
                    'actor_name' => $change->actor->name, 'target_name' => $change->target->name]]);

            return $operation;
        });
        $this->reconcile->run($operation);
    }
}
