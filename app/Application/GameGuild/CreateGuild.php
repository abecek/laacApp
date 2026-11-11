<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildCreatorInterface;
use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class CreateGuild
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
        private ResolveActiveGameDriver $drivers,
        private DatabaseManager $database,
        private GameSyncLock $locks,
        private SynchronizeGuilds $sync,
        private GuildActionLimiter $limiter,
        private GuildCreationAvailability $availability,
        private GuildDescriptionValidator $descriptions,
    ) {}

    /**
     * Persist intent before touching TFS. Prepared/unknown writes are never automatically replayed.
     *
     * @param  array<string, mixed>  $presentation
     *
     * @throws AuthorizationException If fresh portal ownership or verification is missing.
     * @throws ValidationException If configured name or description policies reject input.
     * @throws GuildActionRejectedException If creation is disabled, busy, unsupported or needs source verification.
     * @throws QueryException If the local operation journal cannot be persisted.
     * @throws JsonEncodingException If creation metadata cannot be serialized by the journal cast.
     * @throws InvalidArgumentException If operator limits or source scope are malformed.
     * @throws GameDriverOperationException If the active driver cannot be resolved before any source write.
     * @throws ModelNotFoundException If the actor disappears while acquiring the local intent lock.
     * @throws PDOException If the local intent transaction cannot begin, commit or roll back.
     * @throws Throwable If a local transaction listener fails; source-write failures are translated separately.
     */
    public function create(User $actor, int $characterId, string $name, string $key,
        array $presentation = []): GuildOperation
    {
        $name = $this->name($name);
        $descriptions = $this->descriptions->validate($presentation);
        if (! $this->configuration->enabled('creation_enabled') || ! preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $key)) {
            throw new GuildActionRejectedException('Guild creation is unavailable.');
        }
        $this->access->character($actor, $characterId);
        $lock = $this->locks->acquire(GameSyncDataset::Guilds);
        if ($lock === null) {
            throw new GuildActionRejectedException('Guild synchronization is busy. Please try again.');
        }
        try {
            $operation = $this->write($actor, $characterId, $name, $key, $descriptions);
        } finally {
            $lock->release();
        }
        $this->sync->synchronize(GameSyncDataset::Guilds);

        return $operation->refresh();
    }

    /**
     * @throws ValidationException If the name contains unsafe separators or violates configured bounds/fragments.
     * @throws InvalidArgumentException If configured name bounds are invalid.
     */
    private function name(string $name): string
    {
        $name = trim($name, ' ');
        $minimum = $this->configuration->number('name_minimum_length', 1, 255);
        $maximum = $this->configuration->number('name_maximum_length', $minimum, 255);
        $valid = strlen($name) >= $minimum && strlen($name) <= $maximum
            && preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9]+(?:[ \'-][A-Za-z0-9]+)*$/D', $name);
        foreach (explode(',', (string) config('game-guilds.name_forbidden_fragments')) as $fragment) {
            if (trim($fragment) !== '' && str_contains(strtolower($name), strtolower(trim($fragment)))) {
                $valid = false;
            }
        }
        if (! $valid) {
            throw ValidationException::withMessages([
                'name' => __('The guild name does not meet the configured rules.'),
            ]);
        }

        return $name;
    }

    /**
     * @param  array{description: string|null, short_description: string|null}  $descriptions
     *
     * @throws AuthorizationException If ownership/lifecycle changes before the intent is committed.
     * @throws GuildActionRejectedException If a prior attempt cannot safely be replayed or source rejects creation.
     * @throws QueryException If local journaling fails.
     * @throws JsonEncodingException If the immutable presentation payload cannot be serialized.
     * @throws ValidationException If a known source rejection is translated into public form feedback.
     * @throws InvalidArgumentException If operator limits or source scope are malformed.
     * @throws GameDriverOperationException If the source driver cannot be resolved before writing intent.
     * @throws ModelNotFoundException If the actor disappears before the intent lock is acquired.
     * @throws PDOException If the local intent transaction cannot begin, commit or roll back.
     * @throws Throwable If a local transaction lifecycle listener fails before the source-write catch boundary.
     */
    private function write(
        User $actor,
        int $characterId,
        string $name,
        string $key,
        array $descriptions,
    ): GuildOperation {
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameGuildCreatorInterface) {
            throw new GuildActionRejectedException('The active game profile cannot create guilds.');
        }
        $character = $this->access->character($actor, $characterId);
        $scope = $this->configuration->scope();
        $prior = $this->previous($actor, $character, $name, $key, $descriptions);
        if ($prior !== null) {
            return $prior;
        }
        $this->limiter->creation($actor);
        $operation = $this->database->connection('app')->transaction(function () use ($actor, $scope,
            $character, $name, $key, $descriptions): GuildOperation {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $this->access->character($actor, $character->id);
            $reason = $this->availability->accountReason($actor);
            if ($reason !== null) {
                throw new GuildActionRejectedException($reason);
            }

            return GuildOperation::query()->create([...$scope, 'operation_key' => $key, 'user_id' => $actor->id,
                'action' => 'create', 'state' => 'prepared', 'payload' => [...$descriptions, 'name' => $name,
                    'account_id' => $character->external_account_id,
                    'character_id' => $character->external_character_id, 'created_at' => now()->timestamp]]);
        });
        try {
            $externalId = $driver->createGuild(new GuildCreationData($character->external_account_id,
                $character->external_character_id, $name, $operation->payload['created_at'],
                $this->configuration->number('minimum_level'), $this->configuration->enabled('premium_required'),
                $this->configuration->number('minimum_character_age_days', 0, 36500),
                $this->configuration->number('maximum_led_per_account')));
        } catch (GuildActionRejectedException $exception) {
            $operation->update(['state' => 'failed']);
            throw ValidationException::withMessages(['creation_rejected' => __($exception->getMessage())]);
        } catch (Throwable $exception) {
            report($exception);
            $operation->update(['state' => 'unknown']);
            throw new GuildActionRejectedException('The creation result requires verification. Do not submit again.');
        }
        $operation->update(['state' => 'game_committed',
            'payload' => [...$operation->payload, 'external_guild_id' => $externalId]]);

        return $operation;
    }

    /**
     * An acknowledged engine write can retry projection only, with the exact same actor/source request.
     *
     * @param  array{description: string|null, short_description: string|null}  $descriptions
     *
     * @throws GuildActionRejectedException If a prior intent is ambiguous or belongs to another request.
     * @throws QueryException If the durable intent cannot be read.
     */
    private function previous(User $actor, GameCharacter $character, string $name, string $key,
        array $descriptions): ?GuildOperation
    {
        $prior = GuildOperation::query()->where('operation_key', $key)->first();
        if ($prior !== null && ((int) $prior->user_id !== $actor->id || $prior->payload['name'] !== $name
            || $prior->payload['character_id'] !== $character->external_character_id
            || $prior->payload['account_id'] !== $character->external_account_id
            || ['description' => $prior->payload['description'] ?? null,
                'short_description' => $prior->payload['short_description'] ?? null] !== $descriptions
            || $prior->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()
            || $prior->state !== 'game_committed')) {
            throw new GuildActionRejectedException('This guild operation requires source verification.');
        }

        return $prior;
    }
}
