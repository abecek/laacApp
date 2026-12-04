<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Creation;

use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Throwable;

final readonly class CharacterCreationAccess
{
    public function __construct(private ResolveActiveGameDriver $drivers, private GameDriverConfiguration $settings) {}

    /** Hide unsupported creation without making the dashboard depend on source availability. */
    public function available(User $user): bool
    {
        if (! config('game-character-creation.enabled')) {
            return false;
        }
        try {
            $this->resolve($user);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Bind every call to a fresh verified portal identity and a compatible active source link.
     *
     * @return array{GameCharacterCreatorInterface, UserGameAccountLink, User}
     *
     * @throws AuthorizationException If registration, email, status, driver, or ownership disallows creation.
     */
    public function resolve(User $user): array
    {
        $user = $user->fresh();
        if ($user === null || $user->status !== PublicUserStatus::Active || $user->email_verified_at === null) {
            throw new AuthorizationException;
        }
        if (! config('game-character-creation.enabled')) {
            if (config('game-account.enabled')) {
                report(new AccountMakerSetupException(GameAccountFailureCategory::ConfigurationInvalid,
                    'Character creation was requested while disabled. Configure the starting town, spawn and '
                    .'equipment for your map, then enable GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_'
                    .'CREATION_ENABLED on a profile supporting characters.create. See docs/character-creation.md.'));
            }
            throw new AuthorizationException;
        }
        $link = $user->gameAccountLinks()->where('server_key', $this->settings->serverKey())
            ->where('driver_key', $this->settings->activeDriverKey())
            ->where('driver_profile', $this->settings->profile())
            ->where('status', GameAccountLinkStatus::Active)->first();
        $driver = $this->drivers->resolve();
        if ($link === null || trim((string) $link->external_account_id) === ''
            || ! $driver instanceof GameCharacterCreatorInterface) {
            throw new AuthorizationException;
        }

        return [$driver, $link, $user];
    }
}
