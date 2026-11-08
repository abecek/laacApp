<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameCharacter\CharacterCreationRejectedException;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacterCreationOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class CreateAccountCharacter
{
    public function __construct(
        private CharacterCreationAccess $access,
        private SynchronizeAccountCharacters $sync,
        private DatabaseManager $database,
        private RateLimiter $limiter,
        private CharacterNameConfiguration $names,
    ) {}

    /**
     * A durable submission token prevents duplicate clicks; uncertain commits are never retried as inserts.
     * Return false only when the source creation succeeded but local publication still needs a read-only retry.
     *
     * @throws ValidationException If the public input or request state prevents the operation.
     * @throws AuthorizationException If current user/link/configuration disallows character creation.
     * @throws GameDriverOperationException If the configured driver cannot be resolved.
     * @throws QueryException If the durable journal cannot be read or updated.
     * @throws InvalidArgumentException If character-name limits are misconfigured.
     */
    public function create(User $user, string $requestKey, string $name, ?int $sex, string $template): bool
    {
        $name = $this->names->normalize($name);
        $constraints = $this->names->constraints();
        Validator::make(compact('requestKey', 'name', 'sex', 'template'), [
            'requestKey' => ['required', 'uuid'],
            'name' => ['bail', 'required', 'string', 'max:'.$constraints['maximum'],
                'regex:/^'.$constraints['pattern'].'$/D',
                'not_in:online,deaths,highscores,create'],
            'sex' => ['required', 'integer', 'in:0,1'], 'template' => ['required', 'string', 'max:64'],
        ], ['name.regex' => $this->names->isForbidden($name)
            ? __('This character name is reserved.') : $constraints['message']])->validate();
        if (in_array(mb_strtolower($name), ['online', 'deaths', 'highscores', 'create'], true)) {
            throw ValidationException::withMessages(['name' => __('This character name is reserved.')]);
        }
        [$driver, $link, $user] = $this->access->resolve($user);
        $rateKey = 'character-creation:'.$user->id;
        if ($this->limiter->tooManyAttempts($rateKey, (int) config('game-character-creation.requests_per_minute', 3))) {
            throw ValidationException::withMessages(['creation' => __('Too many character creation requests.')]);
        }
        $this->limiter->hit($rateKey, 60);
        $fingerprint = hash('sha256', serialize([$link->id, $name, $sex, $template]));
        $operation = GameCharacterCreationOperation::query()->firstOrCreate(['request_key' => $requestKey], [
            'user_id' => $user->id, 'link_id' => $link->id, 'server_key' => $link->server_key,
            'driver_key' => $link->driver_key, 'driver_profile' => $link->driver_profile,
            'external_account_id' => $link->external_account_id, 'name' => $name,
            'template_key' => $template, 'sex' => $sex,
            'request_fingerprint' => $fingerprint, 'state' => 'prepared',
        ]);
        if ($operation->user_id !== $user->id || $operation->request_fingerprint !== $fingerprint) {
            throw ValidationException::withMessages(['creation' => __('This creation request cannot be reused.')]);
        }
        if ($operation->wasRecentlyCreated) {
            $this->commit($user, $driver, $link, $operation, compact('name', 'sex', 'template'));
        }
        if (! in_array($operation->state, ['game_committed', 'completed'], true)) {
            throw ValidationException::withMessages(['creation' => __('This creation request requires verification.')]);
        }
        try {
            $this->sync->synchronize($link, $operation->external_character_id);
        } catch (Throwable) {
            return false;
        }
        $operation->update(['state' => 'completed']);

        return true;
    }

    /**
     * Keep the durable intent outside this transaction so ambiguous cross-database outcomes remain visible.
     *
     * @throws ValidationException If the source rejects creation or its commit needs operator verification.
     */
    private function commit(User $user, GameCharacterCreatorInterface $driver, UserGameAccountLink $link,
        GameCharacterCreationOperation $operation, array $input): void
    {
        try {
            $this->database->connection('app')->transaction(function () use ($user, $driver, $link,
                $input, $operation): void {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
                [, $currentLink] = $this->access->resolve($lockedUser);
                if ($currentLink->id !== $link->id
                    || $currentLink->external_account_id !== $link->external_account_id) {
                    throw new RuntimeException('Game account link changed before creation.');
                }
                $id = $driver->createCharacter((string) $link->external_account_id, $lockedUser->nickname,
                    $lockedUser->email, $input['name'], $input['sex'], $input['template'],
                    max(1, min(100, (int) config('game-character-creation.maximum_per_account', 10))));
                $operation->update(['external_character_id' => $id, 'state' => 'game_committed']);
            });
        } catch (CharacterCreationRejectedException $exception) {
            $operation->refresh()->update(['state' => 'failed']);
            $message = $exception instanceof CharacterLimitReachedException
                ? __('You have reached the limit of :maximum characters per account. '
                    .'Characters pending deletion still count toward this limit.', ['maximum' => $exception->maximum])
                : __('Character creation was rejected. Check the name, account limit and selected template.');
            throw ValidationException::withMessages(['creation_rejected' => $message]);
        } catch (Throwable) {
            $operation->refresh()->update(['state' => 'review']);
            throw ValidationException::withMessages(['creation' => __(
                'Character creation could not be confirmed. Contact support before trying again.',
            )]);
        }
    }
}
