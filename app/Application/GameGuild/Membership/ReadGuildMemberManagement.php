<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Membership;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\Data\ManagedGuildMemberData;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\ViewModels\GuildMemberMessages;
use App\Domain\GameGuild\GuildMemberAction;
use App\Domain\GameGuild\GuildMemberPolicy;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use App\Models\GameGuild\GuildMemberOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ReadGuildMemberManagement
{
    public function __construct(
        private GuildActorAccess $access,
        private VerifyGuildOfficer $officers,
        private GuildConfiguration $configuration,
        private GuildQueries $queries,
        private GuildMemberPolicy $policy,
        private GuildMemberMessages $messages,
        private GuildCharacterReservations $reservations,
    ) {}

    /**
     * Ordinary members see only their owned characters; officers see the private roster, without portal identities.
     * All action actors come from eligible owned characters with individually verified current source roles.
     *
     * @return LengthAwarePaginator<int, ManagedGuildMemberData>
     *
     * @throws AuthorizationException If the viewer has no eligible current guild member.
     * @throws GameDriverOperationException If current source roles cannot be resolved.
     * @throws QueryException If scoped ownership, roster, ranks or latest operation results cannot be read.
     */
    public function page(User $user, GameGuild $guild, int $page, int $perPage): LengthAwarePaginator
    {
        $owned = $this->access->characters($user)->keyBy('external_character_id');
        $roles = array_intersect_key($this->officers->characterRoles($user, $guild), $owned->all());
        $officer = in_array('leader', $roles, true) || in_array('vice_leader', $roles, true);
        if (! $officer && ! in_array('member', $roles, true)) {
            throw new AuthorizationException;
        }
        $scope = $this->configuration->scope();
        $membershipQuery = GameGuildMembership::query()->where($scope)->where('guild_id', $guild->external_id)
            ->whereNull('source_missing_at');
        $query = GameCharacter::query()->select('game_characters.*')
            ->whereNull('game_characters.source_missing_at')->where('privileged', false)
            ->whereIn('external_character_id', (clone $membershipQuery)->select('character_id'))
            ->when(! $officer, fn ($query) => $query->whereIn('external_character_id', $owned->keys()));
        foreach ($scope as $field => $value) {
            $query->where('game_characters.'.$field, $value);
        }
        $members = $this->queries->orderMembers($query, $guild)
            ->paginate($this->queries->pageSize($perPage), ['game_characters.*'], 'page', max(1, min(100000, $page)));
        $ids = $members->getCollection()->pluck('external_character_id');
        $blocked = $this->reservations->blockedCharacterIds($scope, $ids->all());
        $memberships = $membershipQuery->whereIn('character_id', $ids)->get()->keyBy('character_id');
        $ranks = GameGuildRank::query()->where($scope)->where('guild_id', $guild->external_id)
            ->whereNull('source_missing_at')->get()->keyBy('external_id');
        $latest = GuildMemberOperation::query()->where('guild_id', $guild->id)->whereIn('character_id', $ids)
            ->selectRaw('MAX(id)')->groupBy('character_id');
        $operations = GuildMemberOperation::query()->whereIn('id', $latest)->get()->keyBy('character_id');

        return $members->through(function (GameCharacter $target) use (
            $guild, $roles, $memberships, $ranks, $operations, $owned, $blocked
        ): ManagedGuildMemberData {
            $rank = $ranks->get($memberships->get($target->external_character_id)?->data['rank_id']);
            $role = $target->external_character_id === $guild->leader_id ? 'leader'
                : match ((int) ($rank?->data['level'] ?? 0)) {
                    1 => 'member', 2 => 'vice_leader', default => 'outsider'
                };
            $operation = $operations->get($target->external_character_id);
            $processing = $this->isProcessing($operation, $target->external_character_id, $blocked);
            $actions = $processing || $target->deletion_pending ? []
                : $this->actions($target->external_character_id, $role, $roles);

            return new ManagedGuildMemberData($target->id, $target->name, (string) ($rank?->data['name'] ?? ''),
                $target->vocation_name ?? '', $target->level, $actions, $processing,
                $this->recentResult($operation, $processing),
                $role === 'leader' && $owned->has($target->external_character_id));
        });
    }

    /**
     * Respect shared reservations and unresolved member records when deriving the row's pending state.
     *
     * @param  list<string>  $blocked
     */
    private function isProcessing(?GuildMemberOperation $operation, string $characterId, array $blocked): bool
    {
        return $operation?->state === 'processing' || in_array($characterId, $blocked, true);
    }

    /** Completed/rejected feedback is temporary; unresolved operations keep their separate pending indicator. */
    private function recentResult(?GuildMemberOperation $operation, bool $processing): ?string
    {
        if ($processing || $operation === null
            || $operation->updated_at->lt(now()->subMinutes(5))) {
            return null;
        }

        return $this->messages->result($operation->result_code);
    }

    /**
     * @param  array<array-key, string>  $roles
     * @return list<string>
     */
    private function actions(string $targetId, string $targetRole, array $roles): array
    {
        $actions = [];
        $orderedActions = [
            GuildMemberAction::Leave,
            GuildMemberAction::Promote,
            GuildMemberAction::Demote,
            GuildMemberAction::Kick,
        ];
        foreach ($orderedActions as $action) {
            foreach ($roles as $actorId => $actorRole) {
                if ($this->policy->allows($action, $actorRole, $targetRole, (string) $actorId === $targetId)) {
                    $actions[] = $action->value;
                    break;
                }
            }
        }

        return $actions;
    }
}
