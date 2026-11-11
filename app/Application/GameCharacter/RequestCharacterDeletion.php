<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Random\RandomException;
use RuntimeException;
use SensitiveParameter;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestCharacterDeletion
{
    public function __construct(
        private CharacterDeletionAccess $access,
        private CharacterDeletionConfiguration $configuration,
        private PublicTwoFactorAuthenticator $twoFactor,
        private Hasher $hasher,
        private RateLimiter $limiter,
        private DatabaseManager $database,
        private ProcessCharacterDeletion $processor,
        private CharacterDeletionGuard $deletions,
    ) {}

    /**
     * Require fresh credentials before creating a durable source intent; never retain passwords or TOTP codes.
     *
     * @throws ValidationException If credentials, rate limit or source eligibility rejects this request.
     * @throws AuthorizationException If current status, source scope or ownership no longer permits deletion.
     * @throws GameDriverOperationException If the configured lifecycle driver cannot be resolved.
     * @throws QueryException If the durable intent or source inspection cannot be persisted/read.
     * @throws RuntimeException If authoritative source inspection cannot be confirmed.
     * @throws InvalidArgumentException If deletion settings are invalid.
     * @throws RandomException If a unique source marker cannot be generated.
     */
    public function request(User $actor, int $characterId, #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code): GameCharacterDeletion
    {
        [$driver, $link, $character, $user] = $this->access->resolve($actor, $characterId);
        $this->authenticate($user, $password, $code);
        if ($character->deletion_pending || $this->deletions->blocks($character)) {
            throw ValidationException::withMessages(['deletion' => __('Character deletion is already in progress.')]);
        }
        $marker = random_int(1_000_000_000_000, PHP_INT_MAX);
        $target = new CharacterDeletionTarget((string) $link->external_account_id, $user->nickname,
            $user->email, $character->external_character_id, $character->name, $marker);
        try {
            $fingerprint = $driver->deletionFingerprint($target);
        } catch (CharacterDeletionRejectedException $exception) {
            throw ValidationException::withMessages(['deletion' => __($exception->getMessage())]);
        }
        $deletion = $this->database->connection('app')->transaction(function () use (
            $user, $link, $character, $marker, $fingerprint,
        ): GameCharacterDeletion {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            [, $currentLink, $current, $fresh] = $this->access->resolve($user, $character->id);
            $current = GameCharacter::query()->lockForUpdate()->findOrFail($current->id);
            if ($this->database->connection('app')->table('guild_character_reservations')
                ->where($current->only(['server_key', 'driver_key', 'driver_profile']))
                ->where('character_id', $current->external_character_id)->exists()) {
                throw ValidationException::withMessages([
                    'deletion' => __('A guild operation is already in progress for this character.'),
                ]);
            }
            $this->assertUnchanged($user, $fresh, $link, $currentLink, $current);
            $deletion = GameCharacterDeletion::query()->create([
                ...$current->only(['server_key', 'driver_key', 'driver_profile', 'external_character_id',
                    'external_account_id']),
                'character_id' => $current->id, 'active_character_id' => $current->id,
                'user_id' => $user->id, 'link_id' => $link->id, 'character_name' => $current->name,
                'account_name' => $user->nickname, 'recipient_email' => $user->email,
                'source_fingerprint' => $fingerprint, 'marker' => $marker,
                'state' => 'marking', 'due_at' => now('UTC')->addHours($this->configuration->hours()),
            ]);
            $current->forceFill(['deletion_pending' => true])->save();

            return $deletion;
        });
        $this->processor->process($deletion->id);

        return $deletion->refresh();
    }

    /**
     * Consume an attempt before expensive hashing/MFA and require an unused authenticator step for this operation.
     *
     * @throws ValidationException If credentials or the per-owner rate limit rejects the request.
     */
    private function authenticate(User $user, #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code): void
    {
        $key = 'character-deletion:'.$user->id;
        if ($this->limiter->tooManyAttempts($key, $this->configuration->attempts())) {
            throw ValidationException::withMessages(['deletion' => __('Too many deletion attempts. Try again later.')]);
        }
        $this->limiter->hit($key, 60);
        if (! $this->hasher->check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        if ($user->hasPublicTwoFactorAuthentication() && ! $this->twoFactor->verifyCode($user, $code)) {
            throw ValidationException::withMessages(['code' => __('Enter a valid, unused two-factor code.')]);
        }
    }

    /**
     * A password/MFA/link change between confirmation and intent creation must revoke this authorization.
     *
     * @throws ValidationException If current state no longer matches what the user authenticated.
     */
    private function assertUnchanged(User $before, User $after, UserGameAccountLink $beforeLink,
        UserGameAccountLink $afterLink, GameCharacter $character): void
    {
        if ($character->deletion_pending || $beforeLink->id !== $afterLink->id
            || $before->password !== $after->password || $before->auth_session_version !== $after->auth_session_version
            || $before->two_factor_confirmed_at != $after->two_factor_confirmed_at
            || $before->getRawOriginal('two_factor_secret') !== $after->getRawOriginal('two_factor_secret')) {
            throw ValidationException::withMessages(['deletion' => __('Account state changed. Reload and retry.')]);
        }
    }
}
