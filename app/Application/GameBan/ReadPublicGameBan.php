<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Models\GameBan\GameAccountBan;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

final readonly class ReadPublicGameBan
{
    public function __construct(private GameBanConfiguration $configuration) {}

    /**
     * Show only a fresh positive observation. Missing or stale data never proves a lack of bans.
     *
     * @throws QueryException If the local ban projection cannot be read.
     */
    public function forCharacter(GameCharacter $character): bool
    {
        $scope = $this->configuration->scope();
        if (! $this->configuration->publicBadge() || $scope !== [
            'server_key' => $character->server_key, 'driver_key' => $character->driver_key,
            'driver_profile' => $character->driver_profile,
        ]) {
            return false;
        }

        return GameAccountBan::query()->where($scope)->where('external_account_id', $character->external_account_id)
            ->where('observed_at', '>=', now('UTC')->subSeconds($this->configuration->staleAfterSeconds()))
            ->where('observed_at', '<=', now('UTC'))
            ->where(fn (Builder $query): Builder => $query->where('expires_at', 0)
                ->orWhere('expires_at', '>=', now()->timestamp))->exists();
    }
}
