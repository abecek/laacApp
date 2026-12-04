<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\Access\GuildReadRateLimiter;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class GuildCatalog extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $query = '';

    #[Url(as: 'per_page')]
    public int $perPage = 25;

    /** Reset navigation after an intentional filter submission; no per-keystroke database requests. */
    public function search(): void
    {
        $this->validate(['query' => ['string', 'max:64'], 'perPage' => ['integer', 'in:25,50,100']]);
        $this->resetPage();
    }

    public function render(
        GuildQueries $queries,
        GuildConfiguration $configuration,
        GuildReadRateLimiter $limiter,
    ): View {
        abort_unless($configuration->enabled(), 404);
        $limiter->check();

        return view('livewire.public.game-guild.guild-catalog', [
            'guilds' => $queries->page(mb_substr($this->query, 0, 64), $this->getPage(), $this->perPage),
        ]);
    }
}
