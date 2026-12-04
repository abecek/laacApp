<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeletionInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Contracts\GameGuildCreatorInterface;
use App\Application\GameGuild\Contracts\GameGuildReaderInterface;
use App\Application\GameGuild\Contracts\GameGuildWarReaderInterface;
use App\Application\GameHouse\Contracts\GameHouseReaderInterface;
use App\Application\ItemShop\Contracts\StandaloneParcelProviderInterface;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;

/**
 * Central capability validation necessarily references each supported operation contract.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GameDriverContractValidator
{
    public function __construct(private readonly GameAccountDriverContractValidator $accountContracts) {}

    /** Verify descriptor integrity and exact agreement between capabilities and reader interfaces. */
    public function validate(GameDriverInterface $driver, string $registeredKey): void
    {
        $descriptor = $driver->descriptor();
        $capabilityValues = array_map(
            static fn (GameDriverCapability $capability): string => $capability->value,
            $descriptor->capabilities,
        );

        if (! $this->validDescriptor($descriptor, $registeredKey, $capabilityValues)) {
            $this->incompatible();
        }

        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::CharacterBulkRead,
            GameCharacterBulkReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::CharacterDeltaRead,
            GameCharacterDeltaReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::OnlineSnapshotRead,
            GameOnlineSnapshotReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::DeathSnapshotRead,
            GameDeathSnapshotReaderInterface::class,
        );
        $this->accountContracts->validate($driver);
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::StandaloneParcelDelivery, StandaloneParcelProviderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::HouseSnapshotRead, GameHouseReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::GuildCreate, GameGuildCreatorInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::GuildSnapshotRead, GameGuildReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::GuildWarSnapshotRead, GameGuildWarReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::CharacterCreate, GameCharacterCreatorInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::CharacterDelete, GameCharacterDeletionInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver, GameDriverCapability::AccountBanManagement, GameBanSourceInterface::class,
        );
    }

    /** @param list<string> $capabilityValues */
    private function validDescriptor(
        GameDriverDescriptor $descriptor,
        string $registeredKey,
        array $capabilityValues,
    ): bool {
        return $descriptor->key === $registeredKey
            && $this->validIdentifier($descriptor->key)
            && $this->validIdentifier($descriptor->profile)
            && $this->validPackageName($descriptor->packageName)
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,31}$/', $descriptor->version) === 1
            && $this->validDisplayName($descriptor->name)
            && count($capabilityValues) === count(array_unique($capabilityValues));
    }

    private function validIdentifier(string $identifier): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $identifier) === 1;
    }

    private function validDisplayName(string $name): bool
    {
        return mb_strlen($name) >= 1
            && mb_strlen($name) <= 128
            && preg_match('/[\x00-\x1F\x7F]/', $name) !== 1;
    }

    private function validPackageName(string $packageName): bool
    {
        if ($packageName === 'built-in') {
            return true;
        }

        return preg_match(
            '/^[a-z0-9][a-z0-9._-]{0,63}\/[a-z0-9][a-z0-9._-]{0,63}$/',
            $packageName,
        ) === 1;
    }

    /**
     * @param  class-string  $interface
     */
    private function capabilityMatchesInterface(
        GameDriverInterface $driver,
        GameDriverCapability $capability,
        string $interface,
    ): void {
        if ($driver->descriptor()->supports($capability) !== is_a($driver, $interface)) {
            $this->incompatible();
        }
    }

    private function incompatible(): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::DriverApiIncompatible,
            'The configured game driver does not satisfy the LAAC driver contract.',
        );
    }
}
