<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameGuild\GuildConfiguration;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListAccountGuildRecruitment
{
    private const int PER_PAGE = 5;

    private const int MAXIMUM_PAGE = 100_000;

    public function __construct(private GuildConfiguration $configuration) {}

    /**
     * Retain terminal history, including unavailable guilds, without exposing a previous owner's applications.
     * Known account snapshots never follow the character to a different TFS account; legacy invitations stay claimable.
     *
     * @param  Collection<int, GameCharacter>  $characters  Already-authorized current owned characters.
     * @return LengthAwarePaginator<int, GuildRecruitmentRequest>
     *
     * @throws QueryException If scoped recruitment history cannot be read.
     */
    public function getPage(User $user, Collection $characters, int $page): LengthAwarePaginator
    {
        // Bound SQL offsets for forged pagination input as well as nonpositive page numbers.
        $currentPage = max(1, min(self::MAXIMUM_PAGE, $page));
        $guildIds = GameGuild::query()
            ->where($this->configuration->scope())
            ->select('id');

        return GuildRecruitmentRequest::query()
            ->with('supersedingGuild')
            ->whereIn('character_id', $characters->pluck('external_character_id'))
            ->whereIn('guild_id', $guildIds)
            ->where(fn ($query) => $query->where('kind', '!=', 'application')->orWhere('user_id', $user->id))
            ->where(fn ($query) => $query->where('state', '!=', 'superseded')
                ->orWhereNull('superseded_from_state')->orWhere('superseded_from_state', '!=', 'officer_review'))
            ->where(function ($query) use ($characters): void {
                $query->whereNull('target_account_id');
                foreach ($characters as $character) {
                    $query->orWhere(fn ($pair) => $pair->where('character_id', $character->external_character_id)
                        ->where('target_account_id', $character->external_account_id));
                }
            })
            ->where(fn ($query) => $query->where('state', 'processing')
                ->orWhereIn('state', ['accepted', 'cancelled', 'rejected', 'expired', 'superseded'])
                ->orWhere(fn ($pending) => $pending->where('state', 'pending')->where('expires_at', '>', now())))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'guildRequestsPage', $currentPage);
    }
}
