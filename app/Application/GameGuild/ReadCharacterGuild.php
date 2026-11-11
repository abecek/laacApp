<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use Illuminate\Database\QueryException;

final readonly class ReadCharacterGuild
{
    public function __construct(
        private GuildQueries $guilds,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * The caller already enforces public character eligibility; membership never depends on portal ownership.
     *
     * @return array{name: string, url: string, rank: string|null}|null
     *
     * @throws QueryException If local guild projections cannot be read.
     */
    public function forCharacter(GameCharacter $character): ?array
    {
        if (! $this->configuration->enabled()
            || $character->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()) {
            return null;
        }
        $membership = GameGuildMembership::query()->where($this->configuration->scope())
            ->where('character_id', $character->external_character_id)->whereNull('source_missing_at')->first();
        if ($membership === null) {
            return null;
        }
        $guild = $this->guilds->guilds()->where('external_id', $membership->guild_id)->first();
        if ($guild === null) {
            return null;
        }
        $rank = GameGuildRank::query()->where($this->configuration->scope())->where('guild_id', $guild->external_id)
            ->where('external_id', $membership->data['rank_id'])->whereNull('source_missing_at')->first();

        return ['name' => $guild->name, 'url' => public_route('guilds.show', ['guildId' => $guild->id]),
            'rank' => $rank === null ? null : (string) $rank->data['name']];
    }

    /**
     * Batch dashboard associations without a source read or per-character query.
     *
     * @param  list<string>  $characterIds
     * @return array<array-key, array{name: string, url: string, id: int, leader: bool}>
     *
     * @throws QueryException If local memberships cannot be read.
     */
    public function forOwnedCharacters(array $characterIds): array
    {
        if (! $this->configuration->enabled()) {
            return [];
        }
        $memberships = GameGuildMembership::query()->where($this->configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $characterIds)->get();
        $rows = $this->guilds->guilds()->whereIn('external_id', $memberships->pluck('guild_id'))
            ->get()->keyBy('external_id');
        $guilds = [];
        foreach ($memberships as $membership) {
            $guild = $rows->get($membership->guild_id);
            if ($guild !== null) {
                $guilds[$membership->character_id] = ['name' => $guild->name, 'id' => $guild->id,
                    'leader' => $membership->character_id === $guild->leader_id,
                    'url' => public_route('guilds.show', ['guildId' => $guild->id])];
            }
        }

        return $guilds;
    }
}
