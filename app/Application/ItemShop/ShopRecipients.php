<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class ShopRecipients
{
    public function __construct(private GameDriverConfiguration $driver) {}

    /** Resolve the active account on the configured game server and profile. */
    public function getAccount(User $user): ?UserGameAccountLink
    {
        $scope = [
            'server_key' => $this->driver->serverKey(),
            'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile(),
        ];
        $link = $user->gameAccountLinks()->where($scope)->where('status', GameAccountLinkStatus::Active)->first();
        if ($link === null || $link->only(array_keys($scope)) !== $scope
            || ! $this->isGameId($link->external_account_id)) {
            return null;
        }

        return $link;
    }

    /** @return Collection<int, GameCharacter> Locally linked characters; TFS verifies ownership again at delivery. */
    public function forUser(User $user): Collection
    {
        $link = $this->getAccount($user);

        return $link === null ? new Collection : $this->forAccount($link);
    }

    /** @return Collection<int, GameCharacter> Characters eligible for delivery on this account. */
    public function forAccount(UserGameAccountLink $link): Collection
    {
        $scope = $link->only(['server_key', 'driver_key', 'driver_profile']);

        return GameCharacter::query()
            ->where($scope)
            ->where('external_account_id', $link->external_account_id)
            ->where('visible', true)
            ->where('privileged', false)
            ->where('deletion_pending', false)
            ->whereNull('source_missing_at')
            ->orderBy('name')
            ->get()
            ->filter(fn (GameCharacter $character): bool => $character->only(array_keys($scope)) === $scope
                && $character->external_account_id === $link->external_account_id
                && $this->isGameId($character->external_character_id));
    }

    private function isGameId(?string $id): bool
    {
        return preg_match('/^[1-9][0-9]{0,9}$/D', $id ?? '') === 1 && (int) $id <= 4_294_967_295;
    }
}
