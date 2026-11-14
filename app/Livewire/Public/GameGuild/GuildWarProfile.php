<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildReadRateLimiter;
use App\Application\GameGuild\GuildWarQueries;
use App\Domain\GameGuild\GuildWarScoring;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class GuildWarProfile extends Component
{
    use WithPagination;

    #[Locked]
    public int $warId;

    /** Render observed totals and raw historical participant names, never guessed links to reused names. */
    public function render(
        GuildWarQueries $queries,
        GuildConfiguration $configuration,
        GuildReadRateLimiter $limiter,
        GuildWarScoring $scoring,
    ): View {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);
        $limiter->check();
        $war = $queries->wars()->findOrFail($this->warId);
        $score = $queries->score($war);

        return view('livewire.public.game-guild.guild-war-profile', ['war' => $war,
            'score' => $score, 'statistics' => $scoring->statistics($score['one'], $score['two']),
            'kills' => $queries->kills($war)->orderByDesc('occurred_at')
                ->orderByDesc('external_id')->paginate(25)]);
    }
}
