<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\GameAccountDashboardData;
use App\Application\GameAccount\Data\OwnedGameCharacterData;
use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Application\GameCharacter\Profiles\PublicCharacterNameNormalizer;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameGuild\ReadCharacterGuild;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameSyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ReadGameAccountDashboard
{
    public function __construct(
        private GameDriverConfiguration $driver,
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterEligibility $eligibility,
        private PublicCharacterNameNormalizer $normalizer,
        private DatabaseManager $database,
        private CharacterDeletionGuard $deletions,
        private ReadCharacterGuild $guilds,
    ) {}

    /**
     * Read ownership, characters, and sync metadata consistently without opening any game connection.
     *
     * @throws InvalidArgumentException When the default public world configuration is invalid.
     * @throws QueryException If the local dashboard projection cannot be read.
     * @throws PDOException If the dashboard read transaction cannot begin, commit or roll back.
     * @throws Throwable If a dashboard transaction lifecycle listener propagates another failure.
     */
    public function forUser(User $user): GameAccountDashboardData
    {
        return $this->database->connection('app')->transaction(function () use ($user): GameAccountDashboardData {
            $serverKey = $this->driver->serverKey();
            $link = $user->gameAccountLinks()->where('server_key', $serverKey)->first();
            if ($link === null) {
                return new GameAccountDashboardData(null);
            }

            if ($link->server_key !== $serverKey || $link->driver_key === 'null'
                || $link->driver_key !== $this->driver->activeDriverKey()
                || $link->driver_profile !== $this->driver->profile()) {
                return new GameAccountDashboardData(GameAccountLinkStatus::ReconciliationRequired);
            }
            if ($link->status !== GameAccountLinkStatus::Active) {
                return new GameAccountDashboardData($link->status);
            }
            if ($link->external_account_id === null || trim($link->external_account_id) === '') {
                return new GameAccountDashboardData(GameAccountLinkStatus::ReconciliationRequired);
            }

            return new GameAccountDashboardData(
                GameAccountLinkStatus::Active,
                $this->characters($link),
                $this->lastSyncAt($link),
                $this->deletions->ownerQuery(GameCharacter::query()->from('game_characters as owned')
                    ->where('owned.server_key', $link->server_key)->where('owned.driver_key', $link->driver_key)
                    ->where('owned.driver_profile', $link->driver_profile)
                    ->where('owned.external_account_id', $link->external_account_id)
                    ->where(fn ($query) => $query->whereNull('owned.source_missing_at')
                        ->orWhere('owned.deletion_pending', true)))->count(),
                max(1, min(100, (int) config('game-character-creation.maximum_per_account', 10))),
                $this->readPremiumStatus($link),
            );
        });
    }

    /** Evaluate expiry on each read so an elapsed subscription never needs a new sync to display as inactive. */
    private function readPremiumStatus(UserGameAccountLink $link): ?bool
    {
        return $link->premium_ends_at === null ? null : $link->premium_ends_at > now()->getTimestamp();
    }

    /**
     * Use the account index and apply the public profile's name-ambiguity rule in the same query.
     *
     * @return list<OwnedGameCharacterData>
     *
     * @throws InvalidArgumentException When the default public world configuration is invalid.
     * @throws QueryException When the local character projection cannot be read.
     */
    private function characters(UserGameAccountLink $link): array
    {
        $publicWorld = $this->worlds->default();
        $publicMatches = $this->eligibility->query($publicWorld)
            ->select([])->selectRaw('COUNT(*)')
            ->whereColumn('game_characters.name_normalized', 'owned.name_normalized')
            ->whereColumn('game_characters.server_key', 'owned.server_key');

        $rows = $this->deletions->ownerQuery(GameCharacter::query()->from('game_characters as owned'))
            ->with('deletionRequest')
            ->select([
                'owned.server_key', 'owned.driver_key', 'owned.driver_profile', 'owned.external_account_id',
                'owned.id', 'owned.name', 'owned.name_normalized', 'owned.level', 'owned.vocation_name',
                'owned.privileged', 'owned.deletion_pending',
                'owned.external_character_id',
            ])
            ->addSelect(['public_profile_matches' => $publicMatches])
            ->where('owned.server_key', $link->server_key)
            ->where('owned.driver_key', $link->driver_key)
            ->where('owned.driver_profile', $link->driver_profile)
            ->where('owned.external_account_id', $link->external_account_id)
            ->where(fn ($query) => $query->where(fn ($normal) => $normal->where('owned.visible', true)
                ->whereNull('owned.source_missing_at'))->orWhere('owned.deletion_pending', true))
            ->orderBy('owned.name_normalized')->orderBy('owned.external_character_id')
            ->get()
            // Indexed string comparisons can be case-insensitive under the application database collation.
            ->filter(static fn (GameCharacter $row): bool => $row->server_key === $link->server_key
                && $row->driver_key === $link->driver_key && $row->driver_profile === $link->driver_profile
                && $row->external_account_id === $link->external_account_id);
        $guilds = $this->guilds->forOwnedCharacters($rows->pluck('external_character_id')->all());

        return $rows->map(fn (GameCharacter $row): OwnedGameCharacterData => new OwnedGameCharacterData(
            $row->name, $row->level, $row->vocation_name, $this->hasPublicProfile($row),
            $row->id, $row->deletion_pending, $row->deletionRequest?->due_at,
            $row->deletionRequest?->state,
            $guilds[$row->external_character_id]['name'] ?? null,
            $guilds[$row->external_character_id]['url'] ?? null,
            $guilds[$row->external_character_id]['id'] ?? null,
            $guilds[$row->external_character_id]['leader'] ?? false,
            isset($guilds[$row->external_character_id]) && ! $row->privileged && ! $row->deletion_pending
                && ! $guilds[$row->external_character_id]['leader'],
        ))
            ->values()
            ->all();
    }

    /** Reject ambiguous or unrouteable names without calling the public profile reader for each row. */
    private function hasPublicProfile(GameCharacter $row): bool
    {
        return ! $row->privileged && (int) $row->getAttribute('public_profile_matches') === 1
            && $this->normalizer->isProfileNameRoutable($row->name, $row->name_normalized);
    }

    /**
     * Report only a successful publication for the same scope, independently of whether rows already exist.
     *
     * @throws QueryException When the local checkpoint cannot be read.
     */
    private function lastSyncAt(UserGameAccountLink $link): ?CarbonImmutable
    {
        $checkpoint = GameSyncCheckpoint::query()
            ->where('server_key', $link->server_key)
            ->where('driver_key', $link->driver_key)
            ->where('driver_profile', $link->driver_profile)
            ->where('dataset', GameSyncDataset::Characters)
            ->first(['last_successful_sync_at']);

        $accountTime = $link->getAttribute('last_character_sync_at');
        $globalTime = $checkpoint?->last_successful_sync_at?->toImmutable()->utc();
        $accountTime = $accountTime === null ? null : new CarbonImmutable($accountTime, 'UTC');

        return $accountTime !== null && ($globalTime === null || $accountTime->greaterThan($globalTime))
            ? $accountTime : $globalTime;
    }
}
