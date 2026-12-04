<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListGuildRecruitmentRequests
{
    public const STATES = ['pending', 'officer_review', 'processing', 'accepted', 'rejected', 'cancelled',
        'expired', 'superseded'];

    public const KINDS = ['application', 'invitation'];

    public const SORTS = ['newest', 'oldest', 'updated', 'expiring'];

    public const PAGE_SIZES = [25, 50, 100];

    public function __construct(private VerifyGuildOfficer $officers) {}

    /**
     * Apply filters only after current source authorization; ordinary members see only their own proposals.
     *
     * @param  array{query: string, state: string, kind: string, sort: string, perPage: int}  $filters
     * @return array{role: string, requests: LengthAwarePaginator<int, GuildRecruitmentRequest>}
     *
     * @throws AuthorizationException If the account no longer belongs to this guild or is ineligible.
     * @throws QueryException If current source authority or the local request page cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the viewer-role check.
     */
    public function page(User $actor, GameGuild $guild, array $filters, int $page): array
    {
        $role = $this->officers->role($actor, $guild);
        if (! in_array($role, ['leader', 'vice_leader', 'member'], true)) {
            throw new AuthorizationException;
        }
        $requests = GuildRecruitmentRequest::query()->with('supersedingGuild')->where('guild_id', $guild->id)
            ->when($role === 'member', fn ($query) => $query->where('actor_user_id', $actor->id));
        if (in_array($filters['state'], self::STATES, true)) {
            $requests->where('state', $filters['state']);
        }
        if (in_array($filters['kind'], self::KINDS, true)) {
            $requests->where('kind', $filters['kind']);
        }
        $this->search($requests, $guild, mb_substr(trim($filters['query']), 0, 64));
        [$column, $direction] = match ($filters['sort']) {
            'oldest' => ['created_at', 'asc'],
            'updated' => ['updated_at', 'desc'],
            'expiring' => ['expires_at', 'asc'],
            default => ['created_at', 'desc'],
        };
        $size = in_array($filters['perPage'], self::PAGE_SIZES, true) ? $filters['perPage'] : 25;
        $requests->orderBy($column, $direction)->orderBy('id', $direction);

        return ['role' => $role, 'requests' => $requests->paginate($size, ['*'], 'page', max(1, min(100000, $page)))];
    }

    /**
     * Search current scoped character names and recorded actors with bound, literal LIKE patterns.
     *
     * @param  Builder<GuildRecruitmentRequest>  $requests
     */
    private function search(Builder $requests, GameGuild $guild, string $text): void
    {
        if ($text === '') {
            return;
        }
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text)).'%';
        $characters = GameCharacter::query()->where($guild->only(['server_key', 'driver_key', 'driver_profile']))
            ->whereNull('source_missing_at')->whereRaw("name_normalized LIKE ? ESCAPE '!'", [$pattern])
            ->select('external_character_id');
        $requests->where(fn ($query) => $query->whereIn('character_id', $characters)
            ->orWhereRaw("LOWER(invited_by_character_name) LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("LOWER(cancelled_by_character_name) LIKE ? ESCAPE '!'", [$pattern]));
    }
}
