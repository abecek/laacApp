<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSkillProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
use Laac\TfsGameDriver\TfsCharacterBulkReader;
use Laac\TfsGameDriver\TfsCharacterRowMapper;

final readonly class LegacyBulkReader extends TfsCharacterBulkReader
{
    public const array SKILLS = ['fist', 'club', 'sword', 'axe', 'dist', 'shielding', 'fishing'];

    public function __construct(
        private LegacyCharacterSchema $profile,
        NekiroTfsPublicVocationPolicy $vocations,
        TfsCharacterRowMapper $mapper,
        private int $world,
    ) {
        parent::__construct($profile, $vocations, $mapper, new NekiroTfsCharacterSkillProfile);
    }

    protected function players(Connection $connection): Builder
    {
        return $connection->table('players')->where('world_id', $this->world)
            ->select([...$this->profile->readColumns(), 'maglevel', 'manaspent']);
    }

    protected function fetchRows(Builder $query): array
    {
        $rows = parent::fetchRows($query);
        $skills = $query->getConnection()->table('player_skills')->whereIn('player_id', array_column($rows, 'id'))
            ->whereBetween('skillid', [0, 6])->get(['player_id', 'skillid', 'value', 'count'])->groupBy('player_id');
        foreach ($rows as $row) {
            foreach ($skills->get($row->id, []) as $skill) {
                $column = 'skill_'.self::SKILLS[(int) $skill->skillid];
                $row->{$column} = $skill->value;
                $row->{$column.'_tries'} = $skill->count;
            }
        }

        return $rows;
    }
}
