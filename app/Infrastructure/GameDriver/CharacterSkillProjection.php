<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterSkillData;
use App\Application\GameDriver\Data\GameSyncContextData;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use stdClass;

final readonly class CharacterSkillProjection
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Batch comparison keeps preview and publication counters aligned without querying each character separately.
     *
     * @param  list<GameCharacterData>  $characters
     * @return array<string, true>
     */
    public function changedIds(GameSyncContextData $context, array $characters): array
    {
        $characters = array_values(array_filter(
            $characters, static fn (GameCharacterData $character): bool => $character->skills !== null,
        ));
        if ($characters === []) {
            return [];
        }
        $ids = array_map(
            static fn (GameCharacterData $character): string => $character->externalCharacterId, $characters,
        );
        $rows = $this->database->connection('app')->table('game_character_skills as skill')
            ->join('game_characters as character', 'character.id', '=', 'skill.game_character_id')
            ->where('character.server_key', $context->serverKey)->whereIn('character.external_character_id', $ids)
            ->select(['character.external_character_id', 'skill.skill_key', 'skill.value', 'skill.progress'])->get();
        $published = [];
        foreach ($rows as $row) {
            $published[$row->external_character_id][$row->skill_key] = [(int) $row->value,
                $row->progress === null ? null : (string) $row->progress];
        }
        $changed = [];
        foreach ($characters as $character) {
            if ($character->skills === null) {
                continue;
            }
            $previous = $published[$character->externalCharacterId] ?? [];
            $next = [];
            foreach ($character->skills as $skill) {
                $next[$skill->key] = [$skill->value, $skill->progress];
            }
            ksort($previous);
            ksort($next);
            if ($previous !== $next) {
                $changed[$character->externalCharacterId] = true;
            }
        }

        return $changed;
    }

    /** @param list<GameCharacterSkillData>|null $skills */
    public function encode(?array $skills): ?string
    {
        return $skills === null ? null : json_encode($skills, JSON_THROW_ON_ERROR);
    }

    /**
     * Replace complete observed skill sets only after their parent rows have been published in the same transaction.
     *
     * @param  Collection<int, stdClass>  $stagingRows
     *
     * @throws \JsonException
     */
    public function publish(GameSyncContextData $context, Collection $stagingRows): void
    {
        $observed = $stagingRows->filter(static fn (object $row): bool => $row->skills !== null);
        if ($observed->isEmpty()) {
            return;
        }
        $connection = $this->database->connection('app');
        $ids = $connection->table('game_characters')->where('server_key', $context->serverKey)
            ->whereIn('external_character_id', $observed->pluck('external_character_id'))
            ->pluck('id', 'external_character_id');
        $connection->table('game_character_skills')->whereIn('game_character_id', $ids->values())->delete();
        $rows = [];
        foreach ($observed as $staged) {
            foreach (json_decode($staged->skills, true, flags: JSON_THROW_ON_ERROR) as $skill) {
                $rows[] = [
                    'game_character_id' => $ids[$staged->external_character_id], 'skill_key' => $skill['key'],
                    'value' => $skill['value'], 'progress' => $skill['progress'],
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            $connection->table('game_character_skills')->insert($chunk);
        }
    }
}
