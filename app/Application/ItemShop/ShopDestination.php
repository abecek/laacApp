<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDriver\Contracts\GameCharacterDeliveryReaderInterface;
use App\Application\GameDriver\Data\GameCharacterDeliveryData;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ShopDestination
{
    public function __construct(
        private GameDriverConfiguration $driver,
        private ResolveActiveGameDriver $activeDriver,
    ) {}

    public function usesCharacterTown(): bool
    {
        return (bool) config('item-shop.use_character_town');
    }

    public function isConfigured(): bool
    {
        return $this->getDefaultTown() !== null;
    }

    /**
     * @return array{id: int, name: ?string}|null
     *
     * @throws ValidationException When the recipient's level cannot be verified or is too low.
     */
    public function getTown(?GameCharacter $character): ?array
    {
        $defaultTown = $this->getDefaultTown();
        $useCharacterTown = $this->usesCharacterTown();
        $minimumLevel = (int) config('item-shop.minimum_character_level', 1);
        if (! $useCharacterTown && ($character === null || $minimumLevel <= 1)) {
            return $defaultTown;
        }
        if ($character === null || $defaultTown === null) {
            return null;
        }

        $source = $this->readRecipient($character);
        $this->assertLevel($source, $minimumLevel);
        if ($useCharacterTown) {
            return $this->getCharacterTown($source, $defaultTown);
        }

        return $defaultTown;
    }

    /**
     * @param  array{id: int, name: null}  $defaultTown
     * @return array{id: int, name: ?string}|null
     */
    private function getCharacterTown(?GameCharacterDeliveryData $source, array $defaultTown): ?array
    {
        if ($source === null || $source->townId < 1) {
            return null;
        }

        return $this->isExcluded($source->townId)
            ? $defaultTown
            : ['id' => $source->townId, 'name' => $source->townName];
    }

    /** @return array{id: int, name: null}|null */
    private function getDefaultTown(): ?array
    {
        $townId = (int) config('item-shop.default_town_id');

        return $townId > 0 && ! $this->isExcluded($townId) ? ['id' => $townId, 'name' => null] : null;
    }

    private function isExcluded(int $townId): bool
    {
        $excluded = array_map(trim(...), explode(',', (string) config('item-shop.excluded_town_ids')));

        return in_array((string) $townId, $excluded, true);
    }

    /** @throws ValidationException When the recipient does not meet the minimum. */
    private function assertLevel(?GameCharacterDeliveryData $source, int $minimumLevel): void
    {
        if ($minimumLevel <= 1) {
            return;
        }
        if ($source === null || $source->level < 1) {
            throw ValidationException::withMessages([
                'character' => __('The selected character’s level could not be verified.'),
            ]);
        }
        if ($source->level < $minimumLevel) {
            throw ValidationException::withMessages([
                'character' => __('The selected character must be at least level :level to buy this offer.', [
                    'level' => $minimumLevel,
                ]),
            ]);
        }
    }

    private function readRecipient(GameCharacter $character): ?GameCharacterDeliveryData
    {
        try {
            $driver = $this->activeDriver->resolve();
            if ($driver instanceof GameCharacterDeliveryReaderInterface) {
                return $driver->readCharacterDelivery($character->external_account_id, $character->external_character_id);
            }
        } catch (RuntimeException $exception) {
            report($exception);
        }

        return null;
    }

    /** Use the local world projection when available; the native receipt supplies the authoritative name. */
    public function getLabel(int $townId): string
    {
        $name = GameHouse::query()->where('server_key', $this->driver->serverKey())
            ->where('driver_key', $this->driver->activeDriverKey())
            ->where('driver_profile', $this->driver->profile())
            ->where('town_id', (string) $townId)
            ->whereNotNull('town_name')
            ->value('town_name');

        return is_string($name) && $name !== '' ? $name : '#'.$townId;
    }
}
