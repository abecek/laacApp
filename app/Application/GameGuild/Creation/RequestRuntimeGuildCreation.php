<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Creation;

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
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates creation intent and bridge delivery. */
final readonly class RequestRuntimeGuildCreation
{
    public const string OPERATION = 'guild.create.v1';

    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
        private GuildActionLimiter $limiter,
        private GuildRecruitmentLocks $locks,
        private GuildCharacterReservations $reservations,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
    ) {}

    /** Return a public reason when the source cannot accept new runtime creation commands. */
    public function getUnavailableReason(): ?string
    {
        try {
            $this->bridge->requireOperation(
                self::OPERATION,
                'The game bridge does not support runtime guild creation.'
            );
        } catch (GameBridgeException $exception) {
            return $exception->getMessage();
        } catch (GameDriverOperationException $exception) {
            report($exception);

            return 'Guild creation requirements could not be checked. Try again later.';
        }

        return null;
    }

    /**
     * Reserve the founder and store the immutable command before attempting delivery.
     *
     * @param  array{description: string|null, short_description: string|null}  $descriptions
     *
     * @throws AuthorizationException If current ownership or lifecycle checks fail.
     * @throws GuildActionRejectedException If another operation owns the founder or creation is unavailable.
     * @throws ValidationException If the actor exceeds the creation rate limit.
     * @throws InvalidArgumentException If the scope or eligibility settings are malformed.
     * @throws ModelNotFoundException If the actor or durable command disappears during submission.
     * @throws QueryException If the intent, reservation or reconciliation diagnostics cannot be persisted.
     * @throws JsonException|JsonEncodingException If the command or journal cannot be serialized.
     * @throws PDOException If the application transaction cannot begin, commit or roll back.
     * @throws Throwable If an application transaction or model listener fails.
     */
    public function request(
        User $actor,
        int $characterId,
        string $name,
        string $key,
        array $descriptions,
        GuildCreationAvailability $availability,
    ): GuildOperation {
        $scope = $this->configuration->scope();
        $operation = $this->database->connection('app')->transaction(function () use (
            $actor, $characterId, $name, $key, $descriptions, $scope, $availability,
        ): GuildOperation {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $character = $this->access->character($actor, $characterId);
            $identity = ['name' => $name, 'account_id' => $character->external_account_id,
                'character_id' => $character->external_character_id];
            $prior = GuildOperation::query()->where($scope)->where('operation_key', $key)->first();
            if ($prior !== null) {
                if ((int) $prior->user_id !== $actor->id || $prior->action !== 'create'
                    || ($prior->payload['bridge_id'] ?? null) !== $key
                    || array_intersect_key($prior->payload, $identity + $descriptions) !== $identity + $descriptions) {
                    throw new GuildActionRejectedException('This guild operation requires source verification.');
                }

                return $prior;
            }
            $reason = $availability->accountReason($actor) ?? $this->getUnavailableReason();
            if ($reason !== null) {
                throw new GuildActionRejectedException($reason);
            }
            $this->limiter->creation($actor);
            $this->locks->character($scope, $character->external_character_id);
            $createdAt = now()->timestamp;
            $payload = json_encode($identity + [
                'created_at' => $createdAt,
                'minimum_level' => $this->configuration->number('minimum_level'),
                'premium_required' => $this->configuration->enabled('premium_required'),
                'minimum_age_days' => $this->configuration->number('minimum_character_age_days', 0, 36500),
                'maximum_led' => $this->configuration->number('maximum_led_per_account'),
            ], JSON_THROW_ON_ERROR);
            GameBridgeOperation::query()->create([...$scope, 'id' => $key, 'user_id' => $actor->id,
                'operation' => self::OPERATION, 'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
                'expires_at' => $createdAt + 120]);
            $this->reservations->acquire($character, $key);

            return GuildOperation::query()->create([...$scope, 'operation_key' => $key, 'user_id' => $actor->id,
                'action' => 'create', 'state' => 'prepared', 'payload' => $identity + $descriptions
                    + ['created_at' => $createdAt, 'bridge_id' => $key]]);
        });
        $this->reconcile->run(GameBridgeOperation::query()->findOrFail($key));

        return $operation->refresh();
    }
}
