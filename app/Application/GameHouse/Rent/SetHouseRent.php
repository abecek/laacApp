<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameHouse\GameHouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel model and validation factories.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates authorized rent edits and their audit.
 */
final readonly class SetHouseRent
{
    public const MAXIMUM = 4294967295;

    public function __construct(
        private HouseConfiguration $configuration,
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
    ) {}

    /**
     * Validate the same gold range for individual and bulk edits.
     *
     * @throws ValidationException If the amount is outside the supported whole-gold range.
     */
    public function parseAmount(mixed $value): int
    {
        $amount = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => self::MAXIMUM]]) : false;
        if ($amount === false) {
            throw ValidationException::withMessages(['rent_override' => 'Enter a valid whole-gold rent amount.']);
        }

        return $amount;
    }

    /**
     * Apply an audited operator edit to a current house in the active source scope.
     *
     * @throws AuthorizationException If the administrator lacks house management permission.
     * @throws ValidationException If the amount or audit reason is invalid.
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     * @throws ModelNotFoundException If the house is no longer current in the configured source.
     * @throws QueryException If the house, permissions or audit cannot be read or persisted.
     * @throws JsonException If the audit data cannot be encoded.
     * @throws PDOException If the house transaction cannot begin, commit or roll back.
     * @throws Throwable If a model or transaction lifecycle callback fails.
     */
    public function edit(int $houseId, mixed $value, string $reason): GameHouse
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::GameHousesManage)) {
            throw new AuthorizationException;
        }
        $amount = $value === null || $value === '' ? null : $this->parseAmount($value);
        $reason = trim($reason);
        if (mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'The audit reason may not exceed 1,000 characters.']);
        }

        return $this->database->connection('app')->transaction(
            /**
             * @throws InvalidArgumentException If the source scope or database configuration is invalid.
             * @throws ModelNotFoundException If the house is no longer current.
             * @throws JsonException If the audit data cannot be encoded.
             * @throws QueryException If the locked house or audit cannot be read or persisted.
             * @throws Throwable If a house model lifecycle listener fails.
             */
            function () use ($houseId, $amount, $reason): GameHouse {
                $house = $this->getCurrentHouses()->lockForUpdate()->findOrFail($houseId);
                $this->setOverride($house, $amount, $reason, $this->permissions->currentAdminUser()?->id);

                return $house;
            },
            3,
        );
    }

    /**
     * Apply a CLI rate to current houses, rechecking any existing override under the individual house lock.
     * Each house commits separately, so a failure leaves previously committed overrides in place.
     *
     * @return array{changed: int, skipped: int, invalid: int}
     *
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     * @throws QueryException If houses or audit records cannot be read or persisted.
     * @throws JsonException If the audit data cannot be encoded.
     * @throws PDOException If a house transaction cannot begin, commit or roll back.
     * @throws RuntimeException If the paginated result is missing its house ID.
     * @throws Throwable If a model or transaction lifecycle callback fails.
     */
    public function assign(int $rate, ?string $town, bool $force, bool $dryRun): array
    {
        $query = $this->getCurrentHouses();
        if ($town !== null) {
            $query->where('town_id', $town);
        }
        $counts = ['changed' => 0, 'skipped' => 0, 'invalid' => 0];
        foreach ($query->lazyById(200) as $house) {
            $result = $this->database->connection('app')->transaction(
                /**
                 * @throws InvalidArgumentException If the source scope or database configuration is invalid.
                 * @throws JsonException If the audit data cannot be encoded.
                 * @throws QueryException If the locked house or audit cannot be read or persisted.
                 * @throws Throwable If a house model lifecycle listener fails.
                 */
                fn (): string => $this->assignHouse($house->id, $rate, $town, $force, $dryRun),
                3,
            );
            $counts[$result]++;
        }

        return $counts;
    }

    /**
     * Recheck any change to town, existing rate or area under the house lock.
     *
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     * @throws QueryException If the house or audit cannot be read or persisted.
     * @throws JsonException If the audit data cannot be encoded.
     * @throws Throwable If a house model lifecycle listener fails.
     */
    private function assignHouse(int $id, int $rate, ?string $town, bool $force, bool $dryRun): string
    {
        $current = $this->getCurrentHouses()->lockForUpdate()->find($id);
        if ($current === null || ($town !== null && $current->town_id !== $town)
            || (! $force && $current->rent_override !== null)) {
            return 'skipped';
        }
        $amount = $this->calculateRent($current->size, $rate);
        if ($amount === null) {
            return 'invalid';
        }
        if ($current->rent_override === $amount) {
            return 'skipped';
        }
        if (! $dryRun) {
            $this->setOverride($current, $amount, "Bulk rent assignment at {$rate} gold per sqm.");
        }

        return 'changed';
    }

    private function calculateRent(int $area, int $rate): ?int
    {
        if ($area <= 0 || $area > self::MAXIMUM || $rate > intdiv(self::MAXIMUM, $area)) {
            return null;
        }

        return $area * $rate;
    }

    /**
     * Limit edits to houses currently present in the configured source.
     *
     * @return Builder<GameHouse>
     *
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     */
    private function getCurrentHouses(): Builder
    {
        return GameHouse::query()->where($this->configuration->getScope())->whereNull('source_missing_at');
    }

    /**
     * Preserve the source projection and record only actual override changes.
     *
     * @throws InvalidArgumentException If the application database configuration is invalid.
     * @throws QueryException If the rent override or audit record cannot be persisted.
     * @throws JsonException If the audit data cannot be encoded.
     * @throws Throwable If a house model lifecycle listener fails.
     */
    private function setOverride(GameHouse $house, ?int $amount, string $reason, ?int $admin = null): void
    {
        $before = $house->rent_override;
        if ($amount === $before) {
            return;
        }
        $house->update(['rent_override' => $amount]);
        $this->database->connection('app')->table('game_house_audits')->insert([
            'house_id' => $house->id, 'admin_id' => $admin, 'created_at' => now(), 'reason' => $reason,
            'data' => json_encode(['rent_override' => ['before' => $before, 'after' => $amount]], JSON_THROW_ON_ERROR),
        ]);
    }
}
