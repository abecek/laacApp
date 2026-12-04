<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deaths;

use App\Application\GameCharacter\Data\PublicCharacterDeathData;
use App\Application\GameCharacter\Data\PublicDeathCause;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDeathsConfiguration;
use App\Application\GameDriver\GameDriverConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use stdClass;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ReadPublicCharacterDeaths
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterEligibility $eligibility,
        private PublicDeathKillerNames $killers,
        private GameDriverConfiguration $driver,
        private GameDeathsConfiguration $config,
        private DatabaseManager $database,
    ) {}

    /**
     * Return null before the first compatible publication and an empty paginator for an empty successful snapshot.
     *
     * @return LengthAwarePaginator<int, PublicCharacterDeathData>|null
     *
     * @throws QueryException|Throwable When the local read model is unavailable.
     */
    public function page(int $page): ?LengthAwarePaginator
    {
        return $this->database->connection('app')->transaction(function () use ($page): ?LengthAwarePaginator {
            $query = $this->snapshotQuery();
            if ($query === null) {
                return null;
            }
            $maximumPage = intdiv(GameDeathsConfiguration::MAXIMUM_GLOBAL_WINDOW, GameDeathsConfiguration::PAGE_SIZE);
            $page = max(1, min($page, $maximumPage + 1));
            $deaths = $query->where('death.in_global_window', true)
                ->paginate(GameDeathsConfiguration::PAGE_SIZE, ['*'], 'page', $page);
            $killers = $this->killers->forRows($deaths->getCollection());

            return $deaths->through(fn (stdClass $row): PublicCharacterDeathData => $this->publicRow($row, $killers));
        });
    }

    /**
     * Read the victim's own retained window, independently of the global cutoff.
     *
     * @return list<PublicCharacterDeathData>|null
     *
     * @throws InvalidArgumentException When the configured profile limit is invalid.
     * @throws QueryException|Throwable When the local read model is unavailable.
     */
    public function forCharacter(string $externalCharacterId): ?array
    {
        return $this->database->connection('app')->transaction(function () use ($externalCharacterId): ?array {
            $query = $this->snapshotQuery();
            if ($query === null) {
                return null;
            }
            $rows = $query->where('death.external_character_id', $externalCharacterId)
                ->limit($this->config->profileLimit())->get();
            $killers = $this->killers->forRows($rows);

            return $rows->map(fn (stdClass $row): PublicCharacterDeathData => $this->publicRow($row, $killers))->all();
        });
    }

    /**
     * Resolve the compatible run and apply current local victim visibility.
     *
     * @throws QueryException When checkpoint metadata cannot be read.
     */
    private function snapshotQuery(): ?Builder
    {
        if ($this->driver->activeDriverKey() === 'null') {
            return null;
        }
        $world = $this->worlds->default();
        $connection = $this->database->connection('app');
        $runId = $connection->table('game_sync_checkpoints as checkpoint')
            ->join('game_sync_runs as run', 'run.id', '=', 'checkpoint.last_run_id')
            ->where('checkpoint.server_key', $world->serverKey)
            ->where('checkpoint.dataset', 'deaths')->where('run.dataset', 'deaths')->where('run.status', 'completed')
            ->where('checkpoint.driver_key', $this->driver->activeDriverKey())
            ->where('checkpoint.driver_profile', $this->driver->profile())
            ->value('checkpoint.last_run_id');
        if ($runId === null) {
            return null;
        }

        return $this->eligibility->query($world)
            ->join('game_character_deaths as death', function (JoinClause $join): void {
                $join->on('death.server_key', '=', 'game_characters.server_key')
                    ->on('death.external_character_id', '=', 'game_characters.external_character_id');
            })
            ->where('game_characters.driver_key', $this->driver->activeDriverKey())
            ->where('game_characters.driver_profile', $this->driver->profile())
            ->where('death.last_sync_run_id', $runId)
            ->select(['death.died_at', 'death.level_at_death', 'death.killer_name', 'death.killer_is_player',
                'game_characters.name as victim_name'])
            ->orderByDesc('death.died_at')->orderBy('death.id')->toBase();
    }

    /** @param array<string, string> $killers */
    private function publicRow(stdClass $row, array $killers): PublicCharacterDeathData
    {
        $sourceName = trim((string) $row->killer_name);
        $cause = match (true) {
            (bool) $row->killer_is_player => PublicDeathCause::Player,
            $sourceName === '' => PublicDeathCause::Unknown,
            // Nekiro writes this marker when there is no last-hit creature.
            strcasecmp($sourceName, 'field item') === 0 => PublicDeathCause::Environment,
            default => PublicDeathCause::Monster,
        };
        $killerName = match ($cause) {
            PublicDeathCause::Player => $killers[$row->killer_name] ?? null,
            PublicDeathCause::Monster => $sourceName,
            default => null,
        };

        return new PublicCharacterDeathData(
            (string) $row->victim_name, new CarbonImmutable($row->died_at, 'UTC'), (int) $row->level_at_death,
            $killerName, $cause,
        );
    }
}
