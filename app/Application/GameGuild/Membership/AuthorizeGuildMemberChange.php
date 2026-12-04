<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Membership;

use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\Data\GuildMemberChangeData;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildMemberAction;
use App\Domain\GameGuild\GuildMemberPolicy;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class AuthorizeGuildMemberChange
{
    public function __construct(
        private GuildActorAccess $access,
        private VerifyGuildOfficer $officers,
        private GuildConfiguration $configuration,
        private CharacterDeletionGuard $deletions,
        private GuildMemberPolicy $policy,
        private GuildLifecycleGuard $lifecycle,
    ) {}

    /**
     * Check each selected character, never infer an alt's privileges from the account's best guild role.
     * The source handler rechecks all engine predicates against the immutable expected membership.
     *
     * @throws AuthorizationException If eligibility, ownership or the selected character's role does not qualify.
     * @throws GuildActionRejectedException If management is disabled or the target is protected/deleting.
     * @throws ModelNotFoundException If the target, scoped membership or rank is unavailable.
     * @throws GameDriverOperationException If current source roles cannot be resolved.
     * @throws QueryException If ownership, lifecycle or membership metadata cannot be read.
     */
    public function check(
        User $user,
        GameGuild $guild,
        int $targetId,
        GuildMemberAction $action,
        ?int $actorId
    ): GuildMemberChangeData {
        $options = $this->options($user, $guild, $targetId, $action);
        $selectedId = $action === GuildMemberAction::Leave ? $targetId : $actorId;
        $selected = $options['characters']->firstWhere('id', $selectedId);
        if (! $selected instanceof GameCharacter) {
            throw new AuthorizationException;
        }

        return new GuildMemberChangeData($selected, $options['target'], $options['membership']);
    }

    /**
     * Batch fresh source roles once; the same selection rules drive the modal and final intent authorization.
     *
     * @return array{target: GameCharacter, membership: GameGuildMembership, characters: Collection<int, GameCharacter>}
     *
     * @throws AuthorizationException If the account is no longer eligible for guild participation.
     * @throws GuildActionRejectedException If management or the target lifecycle prevents mutation.
     * @throws ModelNotFoundException If the scoped target, membership or rank is unavailable.
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws QueryException If current metadata cannot be read.
     */
    public function options(User $user, GameGuild $guild, int $targetId, GuildMemberAction $action): array
    {
        $this->access->user($user);
        $this->lifecycle->mutable($guild, $action->value);
        if (! $this->configuration->enabled('management_enabled') || $guild->source_missing_at !== null
            || $guild->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()) {
            throw new GuildActionRejectedException('Guild management is unavailable.');
        }
        $target = GameCharacter::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->findOrFail($targetId);
        if ($target->privileged || $target->deletion_pending || $this->deletions->blocks($target)) {
            throw new GuildActionRejectedException('The character is protected or pending deletion.');
        }
        $owned = $this->access->characters($user);
        $roles = $this->officers->characterRoles($user, $guild);
        $membership = GameGuildMembership::query()->where($this->configuration->scope())
            ->where('guild_id', $guild->external_id)->where('character_id', $target->external_character_id)
            ->whereNull('source_missing_at')->firstOrFail();
        $rank = GameGuildRank::query()->where($this->configuration->scope())->where('guild_id', $guild->external_id)
            ->where('external_id', $membership->data['rank_id'])->whereNull('source_missing_at')->firstOrFail();
        $targetRole = $target->external_character_id === $guild->leader_id ? 'leader'
            : match ((int) $rank->data['level']) {
                1 => 'member', 2 => 'vice_leader', default => 'outsider'
            };
        $characters = $owned->filter(fn (GameCharacter $character): bool => $this->policy->allows($action,
            $roles[$character->external_character_id] ?? 'outsider', $targetRole,
            $character->external_character_id === $target->external_character_id));

        return ['target' => $target, 'membership' => $membership, 'characters' => $characters];
    }
}
