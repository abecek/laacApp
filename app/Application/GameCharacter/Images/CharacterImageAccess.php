<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

final readonly class CharacterImageAccess
{
    public function __construct(
        private CharacterImageConfiguration $configuration,
        private CharacterDeletionGuard $deletions,
        private GameDriverConfiguration $scope,
    ) {}

    /**
     * Recheck ownership and lifecycle from local authoritative portal state; never write or resolve a TFS driver.
     *
     * @return array{GameCharacter, User}
     *
     * @throws AuthorizationException If the user, source association or character cannot be modified.
     * @throws QueryException If current portal state cannot be read.
     */
    public function resolve(User $actor, int $characterId): array
    {
        $user = $this->eligibleUser($actor);
        $character = GameCharacter::query()->find($characterId);
        if ($character === null) {
            throw new AuthorizationException;
        }
        if ($character->source_missing_at !== null || $character->deletion_pending
            || $this->deletions->blocks($character) || ! $this->matchingScope($character)
            || ! $this->linked($character, $user)) {
            throw new AuthorizationException;
        }

        return [$character, $user];
    }

    /**
     * @throws AuthorizationException If a fresh verified, active portal identity is not available.
     * @throws QueryException If the current portal identity cannot be read.
     */
    private function eligibleUser(User $actor): User
    {
        $user = $actor->fresh();
        if (! $this->configuration->enabled() || $user === null || $user->status !== PublicUserStatus::Active
            || $user->email_verified_at === null) {
            throw new AuthorizationException;
        }

        return $user;
    }

    /** Keep numeric account IDs isolated across differently configured sources. */
    private function matchingScope(GameCharacter $character): bool
    {
        return $character->server_key === $this->scope->serverKey()
            && $character->driver_key === $this->scope->activeDriverKey()
            && $character->driver_profile === $this->scope->profile();
    }

    /**
     * Keep the association locked when called inside the publication transaction.
     *
     * @throws QueryException If the current neutral account association cannot be read.
     */
    private function linked(GameCharacter $character, User $user): bool
    {
        $link = UserGameAccountLink::query()->where('user_id', $user->id)
            ->where($character->only(['server_key', 'driver_key', 'driver_profile', 'external_account_id']))
            ->where('status', GameAccountLinkStatus::Active)->lockForUpdate()->first();
        if ($link === null) {
            return false;
        }
        foreach (['server_key', 'driver_key', 'driver_profile', 'external_account_id'] as $key) {
            if ($link->getAttribute($key) !== $character->getAttribute($key)) {
                return false;
            }
        }

        return true;
    }
}
