<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildReadRateLimiter;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Membership\ReadGuildMemberManagement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class GuildMembers extends Component
{
    use WithPagination;

    #[Locked]
    public int $guildId;

    public int $perPage = 25;

    #[Locked]
    public bool $wasAuthorized = false;

    protected $listeners = ['guild-member-change-requested' => '$refresh'];

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /**
     * Fresh source authority gates private roster reads, including every automatic refresh.
     *
     * @throws HttpException If no public account is authenticated.
     * @throws AuthorizationException If the account no longer has an eligible current guild member.
     * @throws ModelNotFoundException If the scoped guild is unavailable.
     * @throws GameDriverOperationException If source roles cannot be resolved.
     * @throws TooManyRequestsHttpException If the guild read allowance is exceeded.
     * @throws QueryException If current roster, ownership or operations cannot be read.
     */
    public function render(
        GuildQueries $queries,
        ReadGuildMemberManagement $listing,
        GuildReadRateLimiter $limiter,
    ): View {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $limiter->check();
        $guild = $queries->guilds()->findOrFail($this->guildId);
        try {
            $members = $listing->page($user, $guild, $this->getPage(), $this->perPage);
        } catch (AuthorizationException $exception) {
            if (! $this->wasAuthorized) {
                throw $exception;
            }
            $this->redirect(public_route('account.dashboard'));

            return view('livewire.public.game-guild.guild-members-access-changed');
        }
        $this->wasAuthorized = true;

        return view('livewire.public.game-guild.guild-members', ['guild' => $guild,
            'members' => $members]);
    }
}
