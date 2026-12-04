<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Online;

use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameOnlineConfiguration;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class PublicOnlineHistory
{
    public const int BUCKET_COUNT = 96;

    private const int BUCKET_SECONDS = 900;

    public function __construct(
        private DatabaseManager $database,
        private PublicOnlineCharacterQuery $characters,
        private GameOnlineConfiguration $configuration,
        private GameDriverConfiguration $driver,
        private PublicGameWorldRegistry $worlds,
    ) {}

    /**
     * Store the public count inside the publication transaction; do not retain character identities.
     *
     * @throws QueryException If the local count cannot be recorded or expired samples cannot be removed.
     */
    public function record(GameSyncContextData $context, DateTimeInterface $observedAt): void
    {
        $count = $this->characters->forRun(
            $context->serverKey, $context->driverKey, $context->driverProfile, $context->runId,
        )->count();

        $this->samples()->insert([
            'sync_run_id' => $context->runId,
            'server_key' => $context->serverKey,
            'driver_key' => $context->driverKey,
            'driver_profile' => $context->driverProfile,
            'observed_at' => CarbonImmutable::instance($observedAt)->utc(),
            'player_count' => $count,
        ]);
        $this->samples()->where('observed_at', '<', now('UTC')->subDays(30))->delete();
    }

    /**
     * Average successful measurements in UTC quarter-hours, ending with the current partial quarter-hour.
     *
     * @return list<array{slot: int, time: string, count: int}>|null Null hides the chart; an empty list has no data.
     *
     * @throws InvalidArgumentException If the chart flag or default public world is invalid.
     * @throws QueryException If the local history cannot be read.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function chart(): ?array
    {
        $driverKey = $this->driver->activeDriverKey();
        if (! $this->configuration->chartEnabled() || $driverKey === 'null') {
            return null;
        }

        $now = now('UTC');
        $currentBucket = intdiv($now->timestamp, self::BUCKET_SECONDS);
        $firstBucket = $currentBucket - self::BUCKET_COUNT + 1;
        $start = CarbonImmutable::createFromTimestampUTC($firstBucket * self::BUCKET_SECONDS);
        $samples = $this->samples()->where('server_key', $this->worlds->default()->serverKey)
            ->where('driver_key', $driverKey)->where('driver_profile', $this->driver->profile())
            ->whereBetween('observed_at', [$start, $now])->orderBy('observed_at')
            ->cursor();

        $totals = $measurements = [];
        foreach ($samples as $sample) {
            $timestamp = CarbonImmutable::parse($sample->observed_at, 'UTC')->timestamp;
            $bucket = intdiv($timestamp, self::BUCKET_SECONDS);
            $totals[$bucket] = ($totals[$bucket] ?? 0) + (int) $sample->player_count;
            $measurements[$bucket] = ($measurements[$bucket] ?? 0) + 1;
        }

        $points = [];
        foreach ($totals as $bucket => $total) {
            $points[] = [
                'slot' => $bucket - $firstBucket,
                'time' => CarbonImmutable::createFromTimestampUTC($bucket * self::BUCKET_SECONDS)->format('H:i'),
                'count' => (int) round($total / $measurements[$bucket]),
            ];
        }

        return $points;
    }

    /** All history access is local; public page renders never resolve a game driver. */
    private function samples(): Builder
    {
        return $this->database->connection('app')->table('game_online_samples');
    }
}
