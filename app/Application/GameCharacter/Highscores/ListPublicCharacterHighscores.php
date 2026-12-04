<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Highscores;

use App\Application\GameCharacter\Data\PublicCharacterHighscoreEntryData;
use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use Throwable;

final readonly class ListPublicCharacterHighscores
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterConfiguration $configuration,
        private PublicCharacterEligibility $eligibility,
        private PublicHighscoreConfiguration $rankingConfig,
        private GameDriverConfiguration $driver,
        private DatabaseManager $database,
    ) {}

    /**
     * @return LengthAwarePaginator<int, PublicCharacterHighscoreEntryData>
     *
     * @throws Throwable
     */
    public function list(
        string $worldKey,
        ?string $vocationGroupKey,
        int $perPage,
        int $page,
        ?string $category = null,
    ): LengthAwarePaginator {
        if ($page < 1 || ! in_array($perPage, $this->configuration->highscoreResultsPerPageOptions(), true)) {
            throw new InvalidArgumentException('The highscore pagination parameters are invalid.');
        }

        if ($vocationGroupKey !== null
            && preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $vocationGroupKey) !== 1
        ) {
            throw new InvalidArgumentException('The highscore vocation group is invalid.');
        }

        $category ??= $this->rankingConfig->defaultCategory();
        $this->rankingConfig->requireCategory($category);
        $maximum = $this->rankingConfig->maximumResults();
        $query = $this->eligibility->query($this->worlds->requirePublic($worldKey))
            ->when(
                $vocationGroupKey !== null,
                fn ($query) => $query->where('game_characters.vocation_group_key', $vocationGroupKey),
            );
        $this->orderRanking($query, $category);
        $query
            ->orderBy('game_characters.name_normalized')
            ->orderBy('game_characters.external_character_id');

        return $this->database->connection('app')->transaction(function () use (
            $query, $category, $maximum, $perPage, $page,
        ): LengthAwarePaginator {
            // Count at most the public ceiling, never paginate an unbounded result set and trim it afterwards.
            $bounded = (clone $query)->reorder()->select('game_characters.id')->limit($maximum)->toBase();
            $total = $this->database->connection('app')->query()->fromSub($bounded, 'ranked')->count();
            $offset = ($page - 1) * $perPage;
            $length = max(0, min($perPage, $maximum - $offset));
            $rows = $length === 0 ? collect() : $query->offset($offset)->limit($length)->get();

            return $this->entries(new LengthAwarePaginator($rows, $total, $perPage, $page), $page, $perPage, $category);
        });
    }

    /** Only fixed local columns are ordered; an input category is bound as a skill-key value. */
    private function orderRanking(Builder $query, string $category): void
    {
        if ($category === 'level') {
            $query->orderByDesc('game_characters.level')->orderByDesc('game_characters.experience');

            return;
        }
        $query->join('game_character_skills as skill', 'skill.game_character_id', '=', 'game_characters.id')
            ->where('skill.skill_key', $category)
            ->where('game_characters.driver_key', $this->driver->activeDriverKey())
            ->where('game_characters.driver_profile', $this->driver->profile())
            ->addSelect('skill.value as highscore_value')
            ->orderByDesc('skill.value')->orderByDesc('skill.progress');
    }

    private function entries(
        LengthAwarePaginator $characters,
        int $page,
        int $perPage,
        string $category,
    ): LengthAwarePaginator {
        $position = ($page - 1) * $perPage;

        return $characters->through(
            static function (GameCharacter $character) use (&$position, $category): PublicCharacterHighscoreEntryData {
                $position++;

                return new PublicCharacterHighscoreEntryData(
                    $position,
                    $character->name,
                    $character->level,
                    $character->vocation_name,
                    $category === 'level' ? $character->level : (int) $character->getAttribute('highscore_value'),
                );
            },
        );
    }
}
