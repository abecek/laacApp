<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildReadRateLimiter;
use App\Application\GameGuild\GuildWarQueries;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class GuildWarList extends Component
{
    use WithPagination;

    public function render(
        GuildWarQueries $queries,
        GuildConfiguration $configuration,
        GuildReadRateLimiter $limiter,
    ): View {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);
        $limiter->check();

        return view('livewire.public.game-guild.guild-war-list', [
            'wars' => $queries->wars()->latest('id')->paginate(25),
        ]);
    }
}
