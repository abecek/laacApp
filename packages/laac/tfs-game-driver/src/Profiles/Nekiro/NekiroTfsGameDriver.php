<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface as BulkReader;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface as OnlineReader;
use App\Application\GameDriver\Contracts\GameVocationCatalogInterface as VocationCatalog;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Contracts\Container\Container;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Laac\TfsGameDriver\TfsAccountIdentityPolicy;
use Laac\TfsGameDriver\TfsAccountImportReader;
use Laac\TfsGameDriver\TfsAccountSchemaProfile;
use Laac\TfsGameDriver\TfsCharacterBulkReader;
use Laac\TfsGameDriver\TfsGameDriver;
use Laac\TfsGameDriver\TfsWriteFailureClassifier;
use Throwable;

/**
 * Official TFS variant that truthfully adds the verified Nekiro character mapping.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class NekiroTfsGameDriver extends TfsGameDriver implements BulkReader, OnlineReader, VocationCatalog
{
    /**
     * Explicit profile composition keeps schema, vocation, skill, and reader contracts replaceable.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        string $configuredProfile,
        Container $container,
        TfsWriteFailureClassifier $failureClassifier,
        TfsAccountImportReader $importReader,
        TfsAccountIdentityPolicy $identityPolicy,
        private TfsCharacterSchemaProfileInterface $characterSchema,
        private TfsPublicVocationPolicyInterface $publicVocations,
        private TfsCharacterBulkReader $characterReader,
        private NekiroTfsOnlineSnapshotReader $onlineReader,
        private ?TfsCharacterSkillProfileInterface $skills = null,
        ?TfsAccountSchemaProfile $accountSchema = null,
    ) {
        parent::__construct(
            $configuredProfile, $container, $failureClassifier, $importReader, $identityPolicy, $accountSchema,
        );
    }

    public function descriptor(): GameDriverDescriptor
    {
        $descriptor = parent::descriptor();

        return new GameDriverDescriptor(
            key: $descriptor->key,
            name: $descriptor->name,
            packageName: $descriptor->packageName,
            version: $descriptor->version,
            apiVersion: $descriptor->apiVersion,
            profile: $descriptor->profile,
            capabilities: [
                ...$descriptor->capabilities,
                GameDriverCapability::CharacterBulkRead,
                GameDriverCapability::OnlineSnapshotRead,
            ],
        );
    }

    /** Expose the active profile's configured mappings without opening a source connection. */
    public function vocationCatalog(): array
    {
        return $this->publicVocations->vocationCatalog();
    }

    public function readCharacterBulkBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        return $this->characterReader->read($this->readConnection(), $cursor, $limit);
    }

    /** Inspect both account and player tables because this profile advertises both contracts. */
    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        $accountResult = parent::inspectGameSchema();

        try {
            $schema = $this->readConnection()->getSchemaBuilder();
            $hasPlayers = $schema->hasTable('players');
            $columns = $hasPlayers ? $schema->getColumnListing('players') : [];
            $required = [...$this->characterSchema->requiredColumns(), ...($this->skills?->readColumns() ?? [])];
            $missing = array_values(array_diff($required, $columns));
            sort($columns);
            $issues = $accountResult->issueCodes;

            if (! $schema->hasTable('players_online')) {
                $issues[] = 'players_online.table_missing';
            } elseif (! $schema->hasColumn('players_online', 'player_id')) {
                $issues[] = 'players_online.required_columns_missing';
            }

            if (! $hasPlayers) {
                $issues[] = 'players.table_missing';
            } elseif ($missing !== []) {
                $issues[] = 'players.required_columns_missing';
            }

            try {
                $this->publicVocations->ensureIsValid();
            } catch (GameDriverOperationException) {
                $issues[] = 'vocations.file_invalid';
            }

            return new GameSchemaValidationResultData(
                compatible: $accountResult->compatible && $issues === [],
                profile: $accountResult->profile,
                fingerprint: hash('sha256', ($accountResult->fingerprint ?? '').'|'.implode('|', $columns)),
                issueCodes: array_values(array_unique($issues)),
            );
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The TFS character schema could not be inspected.',
                $exception,
            );
        }
    }

    public function readOnlineSnapshotBatch(?GameSyncCursorData $cursor, int $limit): GameOnlineBatchData
    {
        return $this->onlineReader->read($this->readConnection(), $cursor, $limit);
    }
}
