<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Domain\GameGuild\GuildWarScoring;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

final readonly class GuildWarQueries
{
    public function __construct(
        private GuildConfiguration $configuration,
        private GuildWarScoring $scoring,
    ) {}

    /** @return Builder<GameGuildWar> */
    public function wars(?GameGuild $guild = null): Builder
    {
        return GameGuildWar::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->when($guild !== null, fn ($query) => $query->where(fn ($sides) => $sides
                ->where('guild_one_id', $guild->external_id)->orWhere('guild_two_id', $guild->external_id))
                ->where('data->started', '>=', (int) $guild->data['creationdata']));
    }

    /** @return Builder<GameGuildWarKill> */
    public function kills(GameGuildWar $war): Builder
    {
        return GameGuildWarKill::query()->where($this->configuration->scope())->where('war_id', $war->external_id)
            ->whereNull('source_missing_at');
    }

    /**
     * Calculate from the available recorded history, without fabricating an official source winner.
     *
     * @return array{one: int, two: int, outcome: string, policy: string}
     *
     * @throws QueryException If the local event projection cannot be read.
     */
    public function score(GameGuildWar $war): array
    {
        $counts = $this->kills($war)->selectRaw('guild_id, COUNT(*) as total')->groupBy('guild_id')
            ->pluck('total', 'guild_id');
        $one = (int) $counts->get($war->data['guild_one_id'], 0);
        $two = (int) $counts->get($war->data['guild_two_id'], 0);

        $agreement = GuildWarAgreement::withTrashed()->where($this->configuration->scope())->where('state', 'ended')
            ->where('external_war_id', $war->external_id)->where('identities->one->id', $war->guild_one_id)
            ->where('identities->two->id', $war->guild_two_id)->first();
        if ($agreement !== null && $agreement->started_at?->timestamp === (int) ($war->data['started'] ?? 0)) {
            return ['one' => $agreement->final_score['one'], 'two' => $agreement->final_score['two'],
                'outcome' => $agreement->outcome, 'policy' => $war->scoring_policy];
        }

        return ['one' => $one, 'two' => $two,
            'outcome' => $war->scoring_policy !== GuildWarScoring::VERSION || $war->source_missing_at !== null
                ? 'unverified'
                : ($war->state === 'ended' ? $this->scoring->outcome($one, $two) : 'ongoing'),
            'policy' => $war->scoring_policy];
    }
}
