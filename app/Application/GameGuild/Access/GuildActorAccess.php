<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Access;

use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class GuildActorAccess
{
    public function __construct(
        private GuildConfiguration $configuration,
        private CharacterDeletionGuard $deletions,
    ) {}

    /**
     * @throws AuthorizationException If the owner is unverified, inactive or the public module is disabled.
     * @throws QueryException If current portal identity cannot be read.
     */
    public function user(User $actor): User
    {
        $user = $actor->fresh();
        if ($user === null || $user->status !== PublicUserStatus::Active || ! $user->hasVerifiedEmail()
            || ! $this->configuration->enabled()) {
            throw new AuthorizationException;
        }

        return $user;
    }

    /**
     * @return Collection<int, GameCharacter>
     *
     * @throws AuthorizationException If the owner cannot manage guild participation.
     * @throws QueryException If current source-compatible account associations cannot be read.
     */
    public function characters(User $actor): Collection
    {
        $user = $this->user($actor);
        $scope = $this->configuration->scope();
        $accounts = UserGameAccountLink::query()->where($scope)->where('user_id', $user->id)
            ->where('status', GameAccountLinkStatus::Active)->pluck('external_account_id');

        return GameCharacter::query()->where($scope)->whereIn('external_account_id', $accounts)
            ->whereNull('source_missing_at')->where('deletion_pending', false)->where('privileged', false)
            ->orderBy('name')->get()->filter(
                fn (GameCharacter $character): bool => ! $this->deletions->blocks($character));
    }

    /**
     * @throws AuthorizationException If a fresh compatible ownership/lifecycle check fails.
     * @throws QueryException If current character data cannot be read.
     */
    public function character(User $actor, int $characterId): GameCharacter
    {
        $character = $this->characters($actor)->firstWhere('id', $characterId);
        if (! $character instanceof GameCharacter) {
            throw new AuthorizationException;
        }

        return $character;
    }

    /**
     * Resolve presentation permissions from current local observations; source writes must recheck in the driver.
     *
     * @throws AuthorizationException If the account cannot participate in guild management.
     * @throws QueryException If current memberships cannot be read.
     */
    public function role(User $actor, GameGuild $guild): string
    {
        $characters = $this->characters($actor);
        $scope = $this->configuration->scope();
        if ($guild->source_missing_at !== null || $guild->deleted_at !== null
            || $guild->only(array_keys($scope)) !== $scope) {
            throw new AuthorizationException;
        }
        $ids = $characters->pluck('external_character_id')->all();
        if (in_array($guild->leader_id, $ids, true)) {
            return 'leader';
        }
        $members = GameGuildMembership::query()->where($scope)->whereNull('source_missing_at')
            ->where('guild_id', $guild->external_id)->whereIn('character_id', $ids)->get();
        $role = 'outsider';
        foreach ($members as $member) {
            $rank = GameGuildRank::query()->where($scope)->where('external_id', $member->data['rank_id'])
                ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')->first();
            if ($rank !== null && (int) $rank->data['level'] === 2) {
                return 'vice_leader';
            }
            $role = 'member';
        }

        return $role;
    }
}
