<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\Access\GuildReadRateLimiter;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Application\GameGuild\War\ReadPublicGuildWarCards;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class GuildWarList extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $guildId = null;

    #[Url(as: 'status')]
    public string $status = 'all';

    /** Reset pagination when the user changes the local-only status filter. */
    public function updatedStatus(): void
    {
        $this->resetPage($this->paginationName());
    }

    public function render(
        GuildWarQueries $queries,
        GuildConfiguration $configuration,
        GuildReadRateLimiter $limiter,
        ReadPublicGuildWarCards $cards,
        GuildQueries $guilds,
    ): View {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);
        $limiter->check();
        $guild = $this->guildId === null ? null : $guilds->guilds()->findOrFail($this->guildId);
        $status = in_array($this->status, ['active', 'ended'], true) ? $this->status : 'all';
        $wars = $queries->wars($guild)->when($status !== 'all', fn ($query) => $query->where('state', $status))
            ->orderByRaw("CASE WHEN state = 'active' THEN 0 ELSE 1 END")->latest('id')
            ->paginate(25, pageName: $this->paginationName());

        return view('livewire.public.game-guild.guild-war-list', [
            'wars' => $wars, 'cards' => $cards->read($wars->getCollection()), 'selectedStatus' => $status,
        ]);
    }

    /** Embedded war pagination must not move the guild member list or agreement pagination. */
    private function paginationName(): string
    {
        return $this->guildId === null ? 'page' : 'guildWarsPage';
    }
}
