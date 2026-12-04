<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use App\Application\GameDriver\Contracts\GameCharacterDeletionInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class CharacterDeletionAccess
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GameDriverConfiguration $scope,
        private CharacterDeletionConfiguration $configuration,
    ) {}

    /** Hide unsupported actions without connecting to the game source. */
    public function available(User $user): bool
    {
        try {
            return $this->configuration->enabled() && $user->status === PublicUserStatus::Active
                && $user->email_verified_at !== null
                && $this->drivers->resolve() instanceof GameCharacterDeletionInterface;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Resolve an owned local identifier without trusting public names, posted account IDs or stale sessions.
     *
     * @return array{GameCharacterDeletionInterface, UserGameAccountLink, GameCharacter, User}
     *
     * @throws AuthorizationException If identity, link, scope or driver does not permit deletion.
     * @throws GameDriverOperationException If the configured driver cannot be resolved.
     * @throws QueryException If the current identity or ownership link cannot be read.
     * @throws InvalidArgumentException If source configuration is invalid.
     */
    public function resolve(User $user, int $characterId): array
    {
        $user = $user->fresh();
        if (! $this->configuration->enabled() || $user === null || $user->status !== PublicUserStatus::Active
            || $user->email_verified_at === null) {
            throw new AuthorizationException;
        }
        $link = $user->gameAccountLinks()->where('server_key', $this->scope->serverKey())
            ->where('driver_key', $this->scope->activeDriverKey())->where('driver_profile', $this->scope->profile())
            ->where('status', GameAccountLinkStatus::Active)->first();
        $character = GameCharacter::query()->find($characterId);
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameCharacterDeletionInterface || ! $this->owned($character, $link)) {
            throw new AuthorizationException;
        }

        return [$driver, $link, $character, $user];
    }

    /** Apply strict comparisons even if the application's database collation is case-insensitive. */
    private function owned(?GameCharacter $character, ?UserGameAccountLink $link): bool
    {
        return $link !== null && $character !== null && $character->server_key === $link->server_key
            && $character->driver_key === $link->driver_key && $character->driver_profile === $link->driver_profile
            && $character->external_account_id === $link->external_account_id;
    }
}
