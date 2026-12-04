<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\Data\GuildRecruitmentActorData;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final readonly class GuildRecruitmentActors
{
    public function __construct(
        private GuildActorAccess $access,
        private VerifyGuildOfficer $officers,
    ) {}

    /**
     * Intersect owned local identities with their individual current engine roles, not the account's highest role.
     *
     * @return Collection<int, GameCharacter>
     *
     * @throws AuthorizationException If the account/source is no longer eligible.
     * @throws QueryException If ownership or current source roles cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the character-role lookup.
     */
    public function choices(User $actor, GameGuild $guild,
        GuildRecruitmentAction $action = GuildRecruitmentAction::Invite): Collection
    {
        $roles = $this->officers->characterRoles($actor, $guild);
        $allowed = $this->allowedRoles($guild, $action);

        return $this->access->characters($actor)->filter(static function (GameCharacter $character) use (
            $roles, $allowed
        ): bool {
            return in_array($roles[$character->external_character_id] ?? 'outsider', $allowed, true);
        });
    }

    /**
     * Recheck the submitted local ID; the browser's option list is not an authorization boundary.
     *
     * @throws AuthorizationException If this character is not currently owned and individually authorized.
     * @throws QueryException If current source authority cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the character-role lookup.
     */
    public function selected(User $actor, GameGuild $guild, int $characterId,
        GuildRecruitmentAction $action = GuildRecruitmentAction::Invite): GuildRecruitmentActorData
    {
        $character = $this->access->character($actor, $characterId);
        $role = $this->officers->characterRoles($actor, $guild)[$character->external_character_id] ?? 'outsider';
        if (! in_array($role, $this->allowedRoles($guild, $action), true)) {
            throw new AuthorizationException;
        }

        return new GuildRecruitmentActorData($character, $role);
    }

    /** @return list<string> Source roles permitted by the current guild setting or officer-only cancellation. */
    private function allowedRoles(GameGuild $guild, GuildRecruitmentAction $action): array
    {
        return $action === GuildRecruitmentAction::Cancel ? ['leader', 'vice_leader'] : match ($guild->inviter_role) {
            'member' => ['leader', 'vice_leader', 'member'],
            'vice_leader' => ['leader', 'vice_leader'],
            default => ['leader'],
        };
    }
}
