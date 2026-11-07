<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class DatabaseGameCharacterProjectionWriter implements GameCharacterProjectionWriterInterface
{
    private const string STAGING_TABLE = 'game_character_sync_staging_rows';

    public function __construct(private DatabaseManager $database, private CharacterSkillProjection $skills) {}

    /** Start an idempotent, run-scoped staging workspace. */
    public function begin(GameSyncContextData $context): void
    {
        $this->assertCharacterContext($context);

        try {
            $this->connection()->table(self::STAGING_TABLE)->where('sync_run_id', $context->runId)->delete();
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    public function writeBatch(GameSyncContextData $context, array $characters): GameProjectionBatchResultData
    {
        $this->assertCharacterContext($context);

        if ($characters === []) {
            return new GameProjectionBatchResultData(0, 0);
        }

        $externalIds = array_map(
            static fn (GameCharacterData $character): string => $character->externalCharacterId,
            $characters,
        );

        try {
            if ($this->stagingContains($context, $externalIds)) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The game driver repeated a character across synchronization batches.',
                );
            }

            $existing = $this->existingCharacters($context, $externalIds);
            $changedSkills = $this->skills->changedIds($context, $characters);
            $rows = [];
            $created = $updated = 0;

            foreach ($characters as $character) {
                $row = $this->stagingRow($context, $character);
                $published = $existing->get($character->externalCharacterId);
                $created += $published === null ? 1 : 0;
                $updated += $this->isUpdated($published, $row, isset($changedSkills[$character->externalCharacterId]))
                    ? 1 : 0;
                $rows[] = $row;
            }

            $this->connection()->table(self::STAGING_TABLE)->insert($rows);

            return new GameProjectionBatchResultData($created, $updated);
        } catch (GameDriverOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    /** Publish every staged row and mark source-absent rows only after a complete bulk sweep. */
    public function complete(GameSyncContextData $context): int
    {
        $this->assertCharacterContext($context);

        try {
            $this->publishStagingRows($context);
            $missing = $context->mode === GameSyncMode::Bulk ? $this->markMissing($context) : 0;
            $this->connection()->table(self::STAGING_TABLE)->where('sync_run_id', $context->runId)->delete();

            return $missing;
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    /** Remove only the failed run's unpublished rows. */
    public function abort(GameSyncContextData $context): void
    {
        try {
            $this->connection()->table(self::STAGING_TABLE)->where('sync_run_id', $context->runId)->delete();
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    /** @param array<string, bool|int|string|null> $row */
    private function isUpdated(?object $published, array $row, bool $skillChanged): bool
    {
        return $published !== null && ($skillChanged || $this->changed($published, $row));
    }

    /** @param list<string> $externalIds */
    private function stagingContains(GameSyncContextData $context, array $externalIds): bool
    {
        return $this->connection()
            ->table(self::STAGING_TABLE)
            ->where('sync_run_id', $context->runId)
            ->whereIn('external_character_id', $externalIds)
            ->exists();
    }

    /** @param list<string> $externalIds @return Collection<string, object> */
    private function existingCharacters(GameSyncContextData $context, array $externalIds): Collection
    {
        return $this->connection()
            ->table('game_characters')
            ->where('server_key', $context->serverKey)
            ->whereIn('external_character_id', $externalIds)
            ->get()
            ->keyBy('external_character_id');
    }

    /** @return array<string, bool|int|string|null>
     * @throws \JsonException
     */
    private function stagingRow(GameSyncContextData $context, GameCharacterData $character): array
    {
        $timestamp = now()->format('Y-m-d H:i:s');

        return [
            'sync_run_id' => $context->runId,
            'server_key' => $context->serverKey,
            'driver_key' => $context->driverKey,
            'driver_profile' => $context->driverProfile,
            'external_character_id' => $character->externalCharacterId,
            'external_account_id' => $character->externalAccountId,
            'name' => $character->name,
            'name_normalized' => mb_strtolower(trim($character->name)),
            'level' => $character->level,
            'experience' => $character->experience,
            'vocation_key' => $character->vocationKey,
            'vocation_name' => $character->vocationName,
            'vocation_group_key' => $character->vocationGroupKey,
            'vocation_group_name' => $character->vocationGroupName,
            'sex_key' => $character->sexKey,
            'visible' => $character->visible,
            'privileged' => $character->privileged,
            'initial_public_visible' => $character->defaultPublicVisible && ! $character->privileged,
            'last_login_at' => $this->databaseDate($character->lastLoginAt),
            'last_logout_at' => $this->databaseDate($character->lastLogoutAt),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
            'skills' => $this->skills->encode($character->skills),
        ];
    }

    /** @param array<string, bool|int|string|null> $staged */
    private function changed(object $published, array $staged): bool
    {
        foreach ($this->publishedColumns() as $column) {
            $publishedValue = $published->{$column} ?? null;
            $stagedValue = $staged[$column] ?? null;

            if (in_array($column, ['visible', 'privileged'], true)) {
                $publishedValue = (bool) $publishedValue;
                $stagedValue = (bool) $stagedValue;
            }

            if ((string) ($publishedValue ?? '') !== (string) ($stagedValue ?? '')) {
                return true;
            }
        }

        return $published->source_missing_at !== null;
    }

    private function publishStagingRows(GameSyncContextData $context): void
    {
        $this->connection()
            ->table(self::STAGING_TABLE)
            ->where('sync_run_id', $context->runId)
            ->orderBy('id')
            ->chunkById(500, function (Collection $stagingRows) use ($context): void {
                $initial = $this->connection()->table('game_characters')->where('server_key', $context->serverKey)
                    ->whereIn('external_character_id', $stagingRows->pluck('external_character_id')->all())
                    ->where('public_visibility_initialized', false);
                $hidden = $stagingRows->filter(fn (object $row): bool => ! $row->initial_public_visible)
                    ->pluck('external_character_id')->all();
                (clone $initial)->whereIn('external_character_id', $hidden)->update([
                    'public_visible' => false, 'public_visibility_initialized' => true,
                ]);
                (clone $initial)->whereNotIn('external_character_id', $hidden)->update([
                    'public_visible' => true, 'public_visibility_initialized' => true,
                ]);
                $rows = $stagingRows->map(function (object $staged) use ($context): array {
                    $row = [];

                    foreach ($this->publishedColumns() as $column) {
                        $row[$column] = $staged->{$column};
                    }

                    $row['source_missing_at'] = null;
                    $row['public_visible'] = (bool) $staged->initial_public_visible;
                    $row['public_visibility_initialized'] = true;
                    $row['last_sync_run_id'] = $context->runId;
                    $row['created_at'] = $staged->created_at;
                    $row['updated_at'] = now()->format('Y-m-d H:i:s');

                    return $row;
                })->all();

                $this->connection()->table('game_characters')->upsert(
                    $rows,
                    ['server_key', 'external_character_id'],
                    array_merge(
                        array_values(array_diff($this->publishedColumns(), ['server_key', 'external_character_id'])),
                        ['source_missing_at', 'last_sync_run_id', 'updated_at'],
                    ),
                );
                $this->skills->publish($context, $stagingRows);
            });
    }

    private function markMissing(GameSyncContextData $context): int
    {
        return $this->connection()
            ->table('game_characters')
            ->where('server_key', $context->serverKey)
            ->whereNull('source_missing_at')
            ->where(function ($query) use ($context): void {
                $query->whereNull('last_sync_run_id')->orWhere('last_sync_run_id', '<>', $context->runId);
            })
            ->update([
                'source_missing_at' => now()->format('Y-m-d H:i:s'),
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
    }

    /** @return list<string> */
    private function publishedColumns(): array
    {
        return [
            'server_key',
            'driver_key',
            'driver_profile',
            'external_character_id',
            'external_account_id',
            'name',
            'name_normalized',
            'level',
            'experience',
            'vocation_key',
            'vocation_name',
            'vocation_group_key',
            'vocation_group_name',
            'sex_key',
            'visible',
            'privileged',
            'last_login_at',
            'last_logout_at',
        ];
    }

    private function databaseDate(?DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function assertCharacterContext(GameSyncContextData $context): void
    {
        if ($context->dataset !== GameSyncDataset::Characters) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ProjectionFailed,
                'The character projection received an incompatible synchronization context.',
            );
        }
    }

    private function connection(): Connection
    {
        return $this->database->connection('app');
    }

    private function projectionFailed(Throwable $exception): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::ProjectionFailed,
            'The character read model could not be published.',
            $exception,
        );
    }
}
