<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel's standard validation exception factory carries field messages.
 */
final readonly class ManageHouseMetadata
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private HouseConfiguration $configuration,
        private DatabaseManager $database,
    ) {}

    /**
     * Edit only local classification with an audit trail; never reinterpret native owner IDs or mutate TFS.
     *
     * @throws AuthorizationException If the current active admin lacks the house-management permission.
     * @throws ValidationException If type/reason is invalid or native typing cannot be overridden.
     * @throws ModelNotFoundException If this house is outside the active scope or disappeared from the source.
     * @throws QueryException If the locked edit or audit write fails.
     * @throws JsonException If audit metadata cannot be serialized.
     * @throws PDOException If the metadata transaction cannot begin, commit or roll back.
     * @throws Throwable If a model/transaction lifecycle listener propagates another failure.
     */
    public function update(int $houseId, string $type, string $reason): GameHouse
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::GameHousesManage)) {
            throw new AuthorizationException;
        }
        $reason = trim($reason);
        if (! in_array($type, ['house', 'guild_house'], true) || $reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'Select a valid house type and provide an audit reason.',
            ]);
        }

        return $this->database->connection('app')->transaction(function () use ($houseId, $type, $reason): GameHouse {
            $house = GameHouse::query()->where($this->configuration->getScope())->whereNull('source_missing_at')
                ->lockForUpdate()->findOrFail($houseId);
            if ($house->source_type !== null) {
                throw ValidationException::withMessages(['local_type' => 'The active profile defines the house type.']);
            }
            if (HouseAuction::query()->where('active_house_id', $house->id)->exists()) {
                throw ValidationException::withMessages([
                    'local_type' => 'Resolve the active auction before changing house type.',
                ]);
            }
            $before = $house->local_type;
            $house->local_type = $type;
            $house->save();
            $this->database->connection('app')->table('game_house_audits')->insert([
                'house_id' => $house->id, 'admin_id' => $this->permissions->currentAdminUser()?->id,
                'reason' => $reason, 'data' => json_encode(['local_type' => ['before' => $before, 'after' => $type]],
                    JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            return $house;
        });
    }
}
