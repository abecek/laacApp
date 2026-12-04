<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameCharacter\Deaths\PublicDeathKillerNames;
use App\Application\GameGuild\Access\GuildReadRateLimiter;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Application\GameGuild\War\ReadPublicGuildWarCards;
use App\Models\GameGuild\GameGuildWarKill;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class GuildWarProfile extends Component
{
    use WithPagination;

    #[Locked]
    public int $warId;

    /** Render shared war results and link only unambiguous, currently public characters. */
    public function render(
        GuildWarQueries $queries,
        GuildConfiguration $configuration,
        GuildReadRateLimiter $limiter,
        ReadPublicGuildWarCards $cards,
        PublicDeathKillerNames $characters,
    ): View {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);
        $limiter->check();
        $war = $queries->wars()->findOrFail($this->warId);
        $kills = $queries->kills($war)->orderByDesc('occurred_at')->orderByDesc('external_id')->paginate(25);
        $names = $kills->getCollection()->flatMap(fn (GameGuildWarKill $kill): array => [
            (string) $kill->data['killer'], (string) $kill->data['target'],
        ])->values()->all();
        $card = $cards->read(new Collection([$war]))[$war->id];

        return view('livewire.public.game-guild.guild-war-profile', [
            'card' => $card,
            'creditedGuilds' => [$war->guild_one_id => $card->one, $war->guild_two_id => $card->two],
            'characters' => $characters->forNames($names), 'kills' => $kills,
        ]);
    }
}
