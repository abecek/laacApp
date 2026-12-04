<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final readonly class GuildApplicationCharacters
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * Offer only owned, lifecycle-eligible characters without a current membership in any guild.
     * Source admission still rechecks membership; a local projection is not permission to mutate TFS.
     *
     * @return Collection<int, GameCharacter>
     *
     * @throws AuthorizationException If the current account is not eligible for guild participation.
     * @throws QueryException If ownership or current scoped memberships cannot be read.
     */
    public function forUser(User $actor): Collection
    {
        $characters = $this->access->characters($actor);
        $members = GameGuildMembership::query()->where($this->configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $characters->pluck('external_character_id'))
            ->pluck('character_id')->all();

        return $characters->reject(static function (GameCharacter $character) use ($members): bool {
            return in_array($character->external_character_id, $members, true);
        });
    }
}
