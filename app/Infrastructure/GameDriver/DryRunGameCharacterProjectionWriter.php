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

/**
 * Read-only projection that predicts publication counters without creating durable synchronization state.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class DryRunGameCharacterProjectionWriter implements GameCharacterProjectionWriterInterface
{
    /** @var array<string, true> */
    private array $seenExternalIds = [];

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly CharacterSkillProjection $skills,
    ) {}

    public function begin(GameSyncContextData $context): void
    {
        $this->assertCharacterContext($context);
        $this->seenExternalIds = [];
    }

    public function writeBatch(GameSyncContextData $context, array $characters): GameProjectionBatchResultData
    {
        $this->assertCharacterContext($context);
        $externalIds = array_map(
            static fn (GameCharacterData $character): string => $character->externalCharacterId,
            $characters,
        );

        foreach ($externalIds as $externalId) {
            if (isset($this->seenExternalIds[$externalId])) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The game driver repeated a character across synchronization batches.',
                );
            }
        }

        try {
            $existing = $this->existingCharacters($context, $externalIds);
            $changedSkills = $this->skills->changedIds($context, $characters);
            $created = $updated = 0;

            foreach ($characters as $character) {
                $published = $existing->get($character->externalCharacterId);
                $created += $published === null ? 1 : 0;
                $updated += $this->isUpdated($published, $context, $character, $changedSkills) ? 1 : 0;
                $this->seenExternalIds[$character->externalCharacterId] = true;
            }

            return new GameProjectionBatchResultData($created, $updated);
        } catch (GameDriverOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    /** Count rows that a real bulk publication would newly mark as source-missing. */
    public function complete(GameSyncContextData $context): int
    {
        $this->assertCharacterContext($context);

        if ($context->mode !== GameSyncMode::Bulk) {
            return 0;
        }

        try {
            $missing = 0;
            $rows = $this->connection()
                ->table('game_characters')
                ->select(['id', 'external_character_id'])
                ->where('server_key', $context->serverKey)
                ->whereNull('source_missing_at')
                ->orderBy('id')
                ->cursor();

            foreach ($rows as $row) {
                if (! isset($this->seenExternalIds[(string) $row->external_character_id])) {
                    $missing++;
                }
            }

            return $missing;
        } catch (Throwable $exception) {
            $this->projectionFailed($exception);
        }
    }

    public function abort(GameSyncContextData $context): void
    {
        $this->seenExternalIds = [];
    }

    /** @param array<string, true> $changedSkills */
    private function isUpdated(
        ?object $published,
        GameSyncContextData $context,
        GameCharacterData $character,
        array $changedSkills,
    ): bool {
        return $published !== null && (isset($changedSkills[$character->externalCharacterId])
            || $this->changed($published, $context, $character));
    }

    /** @param list<string> $externalIds @return Collection<string, object> */
    private function existingCharacters(GameSyncContextData $context, array $externalIds): Collection
    {
        if ($externalIds === []) {
            return collect();
        }

        return $this->connection()
            ->table('game_characters')
            ->where('server_key', $context->serverKey)
            ->whereIn('external_character_id', $externalIds)
            ->get()
            ->keyBy('external_character_id');
    }

    private function changed(
        object $published,
        GameSyncContextData $context,
        GameCharacterData $character,
    ): bool {
        $values = [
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
            'last_login_at' => $this->databaseDate($character->lastLoginAt),
            'last_logout_at' => $this->databaseDate($character->lastLogoutAt),
        ];

        foreach ($values as $column => $value) {
            $publishedValue = $published->{$column} ?? null;

            if (in_array($column, ['visible', 'privileged'], true)) {
                $publishedValue = (bool) $publishedValue;
                $value = (bool) $value;
            }

            if ((string) ($publishedValue ?? '') !== (string) ($value ?? '')) {
                return true;
            }
        }

        return $published->source_missing_at !== null;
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
                'The character dry run received an incompatible synchronization context.',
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
            'The character read model dry run could not be evaluated.',
            $exception,
        );
    }
}
