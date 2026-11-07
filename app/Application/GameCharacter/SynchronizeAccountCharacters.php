<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameSyncBatchValidator;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\GameSyncRunRecorder;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\DatabaseManager;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class SynchronizeAccountCharacters
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GameSyncLock $locks,
        private GameSyncRunRecorder $runs,
        private GameCharacterProjectionWriterInterface $projection,
        private GameSyncBatchValidator $validator,
        private DatabaseManager $database,
    ) {}

    /**
     * Publish one complete account snapshot under the same lock as bulk; never advance a global checkpoint.
     *
     * @throws RuntimeException If another sync is running or the driver returns an incomplete ownership boundary.
     * @throws Throwable If source read or atomic local publication fails; the old projection is retained.
     */
    public function synchronize(UserGameAccountLink $link, ?string $requiredCharacterId = null): void
    {
        $driver = $this->drivers->resolve();
        $descriptor = $driver->descriptor();
        if (! $driver instanceof GameCharacterCreatorInterface || $descriptor->key !== $link->driver_key
            || $descriptor->profile !== $link->driver_profile) {
            throw new RuntimeException('Account character reader is unavailable.');
        }
        $lock = $this->locks->acquire(GameSyncDataset::Characters);
        if ($lock === null) {
            throw new RuntimeException('Another character sync is running.');
        }
        $run = null;
        try {
            $run = $this->runs->start($link->server_key, $descriptor,
                GameSyncDataset::Characters, GameSyncMode::Delta, null);
            $characters = $driver->readAccountCharacters((string) $link->external_account_id);
            $this->assertOwnership($characters, (string) $link->external_account_id);
            $this->assertCreatedCharacter($characters, $requiredCharacterId);
            $this->validator->characterBatch(new GameCharacterBatchData($characters, null, true), null, 10_000);
            $context = new GameSyncContextData($run->id, $link->server_key, $link->driver_key, $link->driver_profile,
                GameSyncDataset::Characters, GameSyncMode::Delta);
            $this->database->connection('app')->transaction(function () use ($context, $characters, $link, $run): void {
                $this->projection->begin($context);
                foreach (array_chunk($characters, 500) as $batch) {
                    $this->projection->writeBatch($context, $batch);
                }
                $this->projection->complete($context);
                $missing = GameCharacter::query()->where('server_key', $link->server_key)
                    ->where('driver_key', $link->driver_key)->where('driver_profile', $link->driver_profile)
                    ->where('external_account_id', $link->external_account_id)
                    ->where(fn ($query) => $query->whereNull('last_sync_run_id')
                        ->orWhere('last_sync_run_id', '<>', $run->id))
                    ->update(['source_missing_at' => now('UTC')]);
                $this->runs->complete($run, new GameSyncResultData(GameSyncStatus::Completed,
                    'Account characters synchronized.', $run->id, read: count($characters), missing: $missing), null);
                UserGameAccountLink::query()->whereKey($link->id)->update(['last_character_sync_at' => now('UTC')]);
            });
        } catch (Throwable $exception) {
            if ($run !== null) {
                $this->runs->fail($run, GameDriverFailureCategory::SourceUnavailable, 0, 0, 0);
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    /** A lagging/misconfigured read connection must not report a newly created character as published. */
    private function assertCreatedCharacter(array $characters, ?string $requiredId): void
    {
        if ($requiredId !== null && ! in_array($requiredId,
            array_map(fn ($character): string => $character->externalCharacterId, $characters), true)) {
            throw new RuntimeException('Created character is not yet visible on the authoritative read connection.');
        }
    }

    /** Reject even one foreign character before touching the account projection. */
    private function assertOwnership(array $characters, string $accountId): void
    {
        foreach ($characters as $character) {
            if ($character->externalAccountId !== $accountId) {
                throw new RuntimeException('The driver returned characters belonging to another account.');
            }
        }
    }
}
