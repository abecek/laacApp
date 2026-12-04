<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.StaticAccess") Eloquent queries only; no game database reads while rendering. */
final readonly class GuildWarDeclarationOptions
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * Offer only owned eligible leaders, retaining character names to distinguish several guilds on one account.
     *
     * @return Collection<int, GameGuild>
     *
     * @throws AuthorizationException If current ownership/account eligibility changes during the read.
     * @throws QueryException If current ownership, guilds or lifecycle reservations cannot be read.
     */
    public function leaders(?User $user): Collection
    {
        if ($user === null || ! $user->hasVerifiedEmail() || $user->status !== PublicUserStatus::Active
            || ! $this->configuration->isWarDiplomacyEnabled()) {
            return new Collection;
        }
        $characters = $this->access->characters($user)->keyBy('external_character_id');
        $guilds = $this->available()->whereIn('leader_id', $characters->keys())->orderBy('name')->get();
        foreach ($guilds as $guild) {
            $guild->setAttribute('leader_name', $characters->get($guild->leader_id)?->name);
        }

        return $guilds;
    }

    public function allowsDeclarations(): bool
    {
        return $this->configuration->allowsNewWars() && $this->configuration->isWarDiplomacyEnabled();
    }

    /**
     * A bounded literal prefix search backs one search-and-pick control, never a second filtered select.
     *
     * @return Collection<int, GameGuild>
     *
     * @throws QueryException If the local opponent catalog cannot be read.
     */
    public function opponents(string $search, int $actingGuildId): Collection
    {
        $search = mb_strtolower(mb_substr(trim($search), 0, 100));
        if ($search === '' || $actingGuildId < 1) {
            return new Collection;
        }
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);

        return $this->available()->whereKeyNot($actingGuildId)
            ->whereRaw("name_normalized LIKE ? ESCAPE '!'", [$escaped.'%'])
            ->orderBy('name_normalized')->orderBy('id')->limit(10)->get();
    }

    /**
     * Resolve the selected target in the same scope as the chooser; a browser-supplied ID is not authority.
     *
     * @throws ModelNotFoundException If the guild is archived, missing, foreign or pending a lifecycle change.
     * @throws QueryException If the local guild catalog cannot be read.
     */
    public function target(int $guildId): GameGuild
    {
        return $this->available()->findOrFail($guildId);
    }

    /** @return Builder<GameGuild> */
    private function available(): Builder
    {
        return GameGuild::query()->where($this->configuration->scope())->whereNull('deleted_at')
            ->whereNull('source_missing_at')->whereNotIn('id', GuildLifecycleOperation::query()
            ->select('active_guild_id')->whereNotNull('active_guild_id'));
    }
}
