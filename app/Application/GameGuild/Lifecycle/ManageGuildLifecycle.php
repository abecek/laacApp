<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Data\GuildLifecycleIntentData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Coordinates independent authentication, source authority and durable lifecycle consent.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ManageGuildLifecycle
{
    public function __construct(
        private DatabaseManager $database,
        private GuildConfiguration $configuration,
        private GuildActionLimiter $limiter,
        private GuildLifecycleIntents $intents,
        private ProcessGuildLifecycle $processor,
        private AuthorizeGuildLifecycle $authorization,
    ) {}

    /**
     * Authenticate the current owner before unilateral transfer or delayed dissolution; retain no credentials.
     *
     * @throws AuthorizationException If verified current ownership no longer authorizes the action.
     * @throws ValidationException If credentials, rate or input rejects the request.
     * @throws GuildActionRejectedException If source/lifecycle prerequisites reject the operation.
     * @throws ModelNotFoundException If the guild/identity is unavailable.
     * @throws QueryException If source/intent persistence fails.
     * @throws JsonEncodingException If intent evidence cannot be encoded.
     * @throws PDOException If local/source transaction setup fails.
     * @throws Throwable If source resolution, MFA or transaction/reporting extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GameBridgeException If the bridge is disabled, incompatible or unavailable.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws DecryptException If the stored MFA secret cannot be decrypted.
     * @throws InvalidCharactersException If a stored MFA secret contains invalid characters.
     * @throws SecretKeyTooShortException If the stored MFA secret is too short.
     * @throws IncompatibleWithGoogleAuthenticatorException If the stored MFA secret is incompatible.
     * @throws JsonException If immutable command evidence cannot be encoded.
     */
    public function request(User $user, int $guildId, string $action, ?string $target,
        #[SensitiveParameter] string $password, #[SensitiveParameter] string $code): GuildLifecycleOperation
    {
        $this->limiter->management($user);
        Validator::make(['action' => $action], ['action' => ['required', 'in:transfer,dissolve']])->validate();
        $operation = $this->database->connection('app')->transaction(function () use (
            $user, $guildId, $action, $target, $password, $code,
        ) {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $guild = GameGuild::query()->where($this->configuration->scope())->lockForUpdate()->findOrFail($guildId);
            $source = $this->authorization->owner($current, $guild, $password, $code);
            $this->authorization->target($source, $action, $target, 'user');

            return $this->intents->create($guild, new GuildLifecycleIntentData($action, 'user',
                $action === 'transfer' ? $target : null, userId: $current->id));
        }, 3);
        if ($action === 'transfer') {
            $this->processor->process($operation->id);
        }

        return $operation->refresh();
    }

    /**
     * Administrative succession may select any eligible source member; dedicated permission and reason are mandatory.
     *
     * @throws AuthorizationException If the administrator lacks current dedicated permission.
     * @throws ValidationException If action/reason is invalid.
     * @throws GuildActionRejectedException If target, war or source state rejects the action.
     * @throws QueryException If source/intent persistence fails.
     * @throws ModelNotFoundException If the guild disappears.
     * @throws Throwable If source resolution or transaction extensions fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws GameBridgeException If the bridge is disabled, incompatible or unavailable.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws JsonException If immutable command evidence cannot be encoded.
     */
    public function requestAsAdmin(AdminUser $admin, GameGuild $guild, string $action, ?string $target,
        string $reason): GuildLifecycleOperation
    {
        $operation = $this->database->connection('app')->transaction(function () use (
            $admin, $guild, $action, $target, $reason,
        ) {
            $current = GameGuild::query()->where($this->configuration->scope())
                ->lockForUpdate()->findOrFail($guild->id);
            $snapshot = $this->authorization->administrator($admin, $current, $action, $reason);
            $this->authorization->target($snapshot, $action, $target, 'admin');

            return $this->intents->create($current, new GuildLifecycleIntentData($action, 'admin',
                $action === 'transfer' ? $target : null, adminId: $admin->id, reason: $reason));
        }, 3);
        if ($action === 'transfer') {
            $this->processor->process($operation->id);
        }

        return $operation->refresh();
    }

    /**
     * Cancellation only releases unsent dissolution consent; an issued command must be reconciled, never reset.
     *
     * @throws AuthorizationException If current leader/admin authority is absent.
     * @throws GuildActionRejectedException If dissolution is already issued or unavailable.
     * @throws ModelNotFoundException If source/local identity disappeared.
     * @throws QueryException If cancellation/audit fails.
     * @throws Throwable If source verification or model/transaction listeners fail.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws ValidationException If credentials, rate limits or required input reject the action.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     */
    public function cancel(User|AdminUser $actor, int $guildId, string $reason = ''): void
    {
        $this->database->connection('app')->transaction(function () use ($actor, $guildId, $reason): void {
            $guild = GameGuild::query()->where($this->configuration->scope())->lockForUpdate()->findOrFail($guildId);
            if ($actor instanceof User) {
                $this->limiter->management($actor);
            }
            $this->authorization->cancellation($actor, $guild, $reason);
            $operation = GuildLifecycleOperation::query()->where('active_guild_id', $guildId)
                ->lockForUpdate()->first();
            if ($operation === null || $operation->action !== 'dissolve' || $operation->state !== 'waiting'
                || $operation->bridge_operation_id !== null) {
                throw new GuildActionRejectedException('Dissolution can no longer be cancelled.');
            }
            $operation->update(['state' => 'cancelled', 'active_guild_id' => null]);
            // Attribute the cancellation separately from the identity that requested dissolution.
            $operation->user_id = $actor instanceof User ? $actor->id : null;
            $operation->admin_id = $actor instanceof AdminUser ? $actor->id : null;
            $operation->reason = $reason;
            $this->intents->audit($guild, $operation, 'cancelled');
        }, 3);
    }
}
