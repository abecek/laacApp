<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Data\GuildInvitationOptionData;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class ReadGuildInvitationOptions
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
        private GuildQueries $queries,
        private GuildRecruitmentActors $actors,
        private PublicCharacterEligibility $characters,
    ) {}

    /**
     * Resolve every eligible inviter separately, scoped to owned guilds and current source authority.
     * The profile variant additionally requires one public, guildless target; rendering never creates an invitation.
     *
     * @return list<GuildInvitationOptionData>
     *
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws QueryException If local eligibility or current source roles cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function forUser(User $user, ?int $guildId = null, ?string $targetName = null): array
    {
        $options = [];
        if (! $this->configuration->enabled() || ! $this->configuration->enabled('management_enabled')
            || ($targetName !== null && ! $this->targetAvailable($targetName))) {
            return $options;
        }
        try {
            $owned = $this->access->characters($user)->pluck('external_character_id');
        } catch (AuthorizationException) {
            return $options;
        }
        $memberships = GameGuildMembership::query()->where($this->configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $owned)->select('guild_id');
        $guilds = $this->queries->guilds()->where('recruitment_mode', '!=', 'closed')
            ->when($guildId !== null, fn ($query) => $query->whereKey($guildId))
            ->where(fn ($query) => $query->whereIn('external_id', $memberships)->orWhereIn('leader_id', $owned))
            ->orderBy('name')->get();
        foreach ($guilds as $guild) {
            try {
                $characters = $this->actors->choices($user, $guild);
            } catch (AuthorizationException) {
                continue;
            }
            foreach ($characters as $character) {
                $options[] = new GuildInvitationOptionData($guild->id, $guild->name, $character->id,
                    $character->name);
            }
        }

        return $options;
    }

    /**
     * Derive the destination guild from one authorized character rather than accepting a browser-supplied guild.
     *
     * @throws AuthorizationException If the selected inviter is no longer eligible for this invitation.
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws QueryException If local eligibility or source roles cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function selected(User $user, int $characterId, ?int $guildId = null,
        ?string $targetName = null): GuildInvitationOptionData
    {
        foreach ($this->forUser($user, $guildId, $targetName) as $option) {
            if ($option->characterId === $characterId) {
                return $option;
            }
        }

        throw new AuthorizationException;
    }

    /**
     * Do not expose invitation controls for hidden, ambiguous, deleting, cross-profile or already-member targets.
     *
     * @throws QueryException If local character or membership observations cannot be read.
     */
    private function targetAvailable(string $name): bool
    {
        $scope = $this->configuration->scope();
        $targets = $this->characters->queryForServer($scope['server_key'])
            ->where('driver_key', $scope['driver_key'])->where('driver_profile', $scope['driver_profile'])
            ->where('name_normalized', mb_strtolower(trim($name)))->limit(2)->get();
        if ($targets->count() !== 1) {
            return false;
        }

        return ! GameGuildMembership::query()->where($scope)->whereNull('source_missing_at')
            ->where('character_id', $targets->sole()->external_character_id)->exists();
    }
}
