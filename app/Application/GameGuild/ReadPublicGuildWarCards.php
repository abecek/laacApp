<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameGuild\Data\PublicGuildWarCardData;
use App\Application\GameGuild\War\ReadSourceGuildWarResult;
use App\Domain\GameGuild\GuildWarScoring;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final readonly class ReadPublicGuildWarCards
{
    public function __construct(
        private GuildConfiguration $configuration,
        private GuildWarScoring $scoring,
        private ReadSourceGuildWarResult $sourceResults,
    ) {}

    /**
     * Batch local scores, agreements and participant links for the current page; never read the live game DB.
     *
     * @param  Collection<int, GameGuildWar>  $wars
     * @return array<int, PublicGuildWarCardData>
     *
     * @throws QueryException If local projections cannot be read.
     */
    public function read(Collection $wars): array
    {
        if ($wars->isEmpty()) {
            return [];
        }
        $kills = GameGuildWarKill::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->whereIn('war_id', $wars->pluck('external_id'))->selectRaw('war_id,guild_id,COUNT(*) AS total')
            ->groupBy('war_id', 'guild_id')->get()->groupBy('war_id');
        $agreements = GuildWarAgreement::withTrashed()->where($this->configuration->scope())
            ->whereIn('external_war_id', $wars->pluck('external_id'))->get()->groupBy('external_war_id');
        $guilds = GameGuild::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->whereIn('external_id', $wars->pluck('guild_one_id')->merge($wars->pluck('guild_two_id')))
            ->get()->keyBy('external_id');
        $cards = [];
        foreach ($wars as $war) {
            $agreement = $agreements->get($war->external_id)?->first(
                fn (GuildWarAgreement $candidate): bool => $this->isMatching($candidate, $war),
            );
            $counts = $kills->get($war->external_id)?->pluck('total', 'guild_id');
            $score = ['one' => (int) $counts?->get($war->guild_one_id, 0),
                'two' => (int) $counts?->get($war->guild_two_id, 0), 'outcome' => 'ongoing'];
            if ($war->state === 'ended') {
                $score = $this->terminalScore($war, $agreement, $score);
            }
            $stats = $this->scoring->statistics($score['one'], $score['two']);
            $sides = [];
            foreach (['one' => 'name1', 'two' => 'name2'] as $side => $field) {
                $guild = $guilds->get($war->{'guild_'.$side.'_id'});
                $sides[$side] = ['name' => (string) $war->data[$field],
                    'url' => $this->participantUrl($war, $guild), ...$stats[$side]];
            }
            $cards[$war->id] = new PublicGuildWarCardData($war->id, $war->state, $score['outcome'],
                $sides['one'], $sides['two'], (int) ($war->data['started'] ?? 0),
                (int) ($war->data['ended'] ?? 0), $agreement === null ? null : (int) $agreement->terms['frag_limit']);
        }

        return $cards;
    }

    /**
     * Preserve peace/admin decisions and frozen scores, including archived agreements and source-first endings.
     *
     * @param  array{one: int, two: int, outcome: string}  $recorded
     * @return array{one: int, two: int, outcome: string}
     */
    private function terminalScore(GameGuildWar $war, ?GuildWarAgreement $agreement, array $recorded): array
    {
        if ($agreement?->state === 'ended' && $agreement->final_score !== null) {
            return ['one' => $agreement->final_score['one'], 'two' => $agreement->final_score['two'],
                'outcome' => (string) $agreement->outcome];
        }

        return $this->sourceResults->read($war) ?? [...$recorded, 'outcome' => 'unverified'];
    }

    /** Numeric IDs alone are insufficient after source deletion or rollback; also match sides and actual start. */
    private function isMatching(GuildWarAgreement $agreement, GameGuildWar $war): bool
    {
        return $agreement->started_at?->timestamp === (int) ($war->data['started'] ?? 0)
            && $agreement->identities['one']['id'] === $war->guild_one_id
            && $agreement->identities['two']['id'] === $war->guild_two_id;
    }

    /** Missing, deleted or newer reused guild IDs retain historical names without misleading links. */
    private function participantUrl(GameGuildWar $war, ?GameGuild $guild): ?string
    {
        return $guild !== null && $guild->source_created_at <= (int) ($war->data['started'] ?? 0)
            ? public_route('guilds.show', ['guildId' => $guild->id]) : null;
    }
}
