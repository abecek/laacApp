<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use Illuminate\Database\Eloquent\Builder;

final readonly class CharacterDeletionGuard
{
    /**
     * Hide active intents and completed tombstones, even if a source rollback republishes the external ID.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    public function publicQuery(Builder $query): Builder
    {
        return $this->exclude($query, 'game_characters', ['marking', 'pending', 'cancelling', 'purging', 'completed']);
    }

    /**
     * Owners still see in-flight requests; a rollback cannot recreate a completed character in their dashboard.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    public function ownerQuery(Builder $query): Builder
    {
        return $this->exclude($query, 'owned', ['completed']);
    }

    /** Prevent other character mutations from bypassing durable intent after projection rebuilding. */
    public function blocks(GameCharacter $character): bool
    {
        return GameCharacterDeletion::query()->where($character->only([
            'server_key', 'driver_key', 'driver_profile', 'external_character_id',
        ]))->whereNotIn('state', ['cancelled', 'failed'])->exists();
    }

    /**
     * Only trusted query aliases are used here, never identifiers supplied by HTTP clients.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    private function exclude(Builder $query, string $alias, array $states): Builder
    {
        return $query->whereNotExists(function ($subquery) use ($alias, $states): void {
            $subquery->selectRaw('1')->from('game_character_deletions as deletion_guard');
            foreach (['server_key', 'driver_key', 'driver_profile', 'external_character_id'] as $column) {
                $subquery->whereColumn('deletion_guard.'.$column, $alias.'.'.$column);
            }
            $subquery->whereIn('deletion_guard.state', $states);
        });
    }
}
