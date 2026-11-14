<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildWarQueries;
use App\Domain\GameGuild\GuildWarScoring;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

final readonly class ReadGuildWarAgreements
{
    public function __construct(
        private GuildConfiguration $configuration,
        private GuildWarQueries $wars,
        private GuildWarScoring $scoring,
    ) {}

    /** @return Builder<GuildWarAgreement> */
    public function query(?int $guildId = null): Builder
    {
        return GuildWarAgreement::query()->with(['guildOne', 'guildTwo'])->where($this->configuration->scope())
            ->when($guildId, fn ($query) => $query->where(fn ($sides) => $sides
                ->where('guild_one_id', $guildId)->orWhere('guild_two_id', $guildId)));
    }

    /** Link only a surviving matching incarnation; archived/source-missing guilds retain plain historical names. */
    public function participantUrl(GuildWarAgreement $agreement, string $side): ?string
    {
        $guild = ['one' => $agreement->guildOne, 'two' => $agreement->guildTwo][$side] ?? null;
        $identity = $agreement->identities[$side] ?? null;
        if ($guild === null || $guild->deleted_at !== null || $guild->source_missing_at !== null
            || $guild->external_id !== $identity['id']
            || (string) $guild->source_created_at !== $identity['created']
            || $guild->only(['server_key', 'driver_key', 'driver_profile']) !==
                $agreement->only(['server_key', 'driver_key', 'driver_profile'])) {
            return null;
        }

        return public_route('guilds.show', ['guildId' => $guild->id]);
    }

    /**
     * Confirmed terminal totals are independent of later source retention and sync incompleteness.
     *
     * @return array<string, array{kills: int, deaths: int, ratio: string}>
     *
     * @throws QueryException If the local war/kill projection cannot be read.
     */
    public function statistics(GuildWarAgreement $agreement): array
    {
        $score = $agreement->final_score ?? ['one' => 0, 'two' => 0];
        if ($agreement->final_score === null && $agreement->external_war_id !== null) {
            $source = GameGuildWar::query()->where($this->configuration->scope())
                ->where('external_id', $agreement->external_war_id)->first();
            if ($source !== null) {
                $score = $this->wars->score($source);
            }
        }

        return $this->scoring->statistics($score['one'], $score['two']);
    }
}
