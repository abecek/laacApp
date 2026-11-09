<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\GuildReadRateLimiter;
use App\Application\GameGuild\GuildWarQueries;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Documented propagated exception imports count toward PHPMD coupling without adding runtime dependencies.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GuildProfile extends Component
{
    use WithPagination;

    #[Locked]
    public int $guildId;

    #[Url(as: 'per_page')]
    public int $perPage = 25;

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /**
     * Resolve public members independently of portal ownership; privileged viewers do not bypass public visibility.
     *
     * @throws AuthorizationException If a signed-in account loses eligibility before resolving its local guild role.
     * @throws ModelNotFoundException If the requested guild is unavailable in the active source scope.
     * @throws QueryException If the public guild/member projections cannot be read.
     * @throws InvalidArgumentException If the public world or guild page-size configuration is malformed.
     * @throws TooManyRequestsHttpException If the public guild-read rate limit is exceeded.
     * @throws PDOException If the online-status read transaction cannot begin, commit or roll back.
     * @throws Throwable If the online-status reader propagates a transaction lifecycle failure.
     */
    public function render(GuildQueries $queries, GuildConfiguration $configuration, GuildActorAccess $access,
        GuildWarQueries $warQueries, GuildReadRateLimiter $limiter): View
    {
        abort_unless($configuration->enabled(), 404);
        $limiter->check();
        $guild = $queries->guilds()->findOrFail($this->guildId);
        $user = auth()->user();
        $role = 'outsider';
        if ($user instanceof User && $user->status === PublicUserStatus::Active && $user->hasVerifiedEmail()) {
            $role = $access->role($user, $guild);
        }

        return view('livewire.public.game-guild.guild-profile', ['guild' => $guild, 'role' => $role,
            'leader' => $queries->leader($guild),
            'memberCount' => $queries->memberCount($guild),
            'averageLevel' => $queries->members($guild)->avg('game_characters.level'),
            'members' => $queries->memberPage($guild, $this->getPage(), $this->perPage),
            'wars' => $configuration->enabled('wars_enabled')
                ? $warQueries->wars($guild)->latest('id')->limit(10)->get() : [],
        ]);
    }
}
