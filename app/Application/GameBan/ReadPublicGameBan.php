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
        return $this->forCharacters([$character])[$character->external_account_id] ?? false;
    }

    /**
     * Resolve a whole listing with one local query, sharing profile freshness and privacy rules.
     *
     * @param  iterable<GameCharacter>  $characters
     * @return array<array-key, bool>
     *
     * @throws QueryException If current public ban observations cannot be read.
     */
    public function forCharacters(iterable $characters): array
    {
        $scope = $this->configuration->scope();
        if (! $this->configuration->publicBadge()) {
            return [];
        }
        $accounts = [];
        foreach ($characters as $character) {
            if ($character->only(array_keys($scope)) === $scope) {
                $accounts[] = $character->external_account_id;
            }
        }
        if ($accounts === []) {
            return [];
        }

        $banned = GameAccountBan::query()->where($scope)->whereIn('external_account_id', array_unique($accounts))
            ->where('observed_at', '>=', now('UTC')->subSeconds($this->configuration->staleAfterSeconds()))
            ->where('observed_at', '<=', now('UTC'))
            ->where(fn (Builder $query): Builder => $query->where('expires_at', 0)
                ->orWhere('expires_at', '>=', now()->timestamp))->pluck('external_account_id')->all();

        return array_fill_keys($banned, true);
    }
}
