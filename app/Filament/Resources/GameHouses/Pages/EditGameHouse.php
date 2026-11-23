<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Application\GameHouse\ManageHouseMetadata;
use App\Application\GameHouse\Rent\SetHouseRent;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Models\GameHouse\GameHouse;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class EditGameHouse extends EditRecord
{
    protected static string $resource = GameHouseResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException If the current admin loses house management access.
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     * @throws ValidationException If house type, rent amount or audit reason is invalid.
     * @throws ModelNotFoundException If the source-scoped house is no longer current.
     * @throws QueryException If house state, permissions or audit records cannot be read or persisted.
     * @throws JsonException If audit data cannot be encoded.
     * @throws PDOException If the metadata transaction cannot begin, commit or roll back.
     * @throws Throwable If a model or transaction lifecycle listener propagates another failure.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof GameHouse);

        return app(DatabaseManager::class)->connection('app')->transaction(function () use ($record, $data): Model {
            $reason = trim((string) ($data['reason'] ?? ''));
            $house = app(SetHouseRent::class)->edit(
                $record->id,
                $data['rent_override'] ?? null,
                $reason === '' ? 'Rent override updated in the admin panel.' : $reason,
            );
            $type = $data['local_type'] ?? $house->local_type;
            if ($type !== $house->local_type) {
                return app(ManageHouseMetadata::class)->update(
                    $house->id,
                    (string) $type,
                    $reason === '' ? 'House type updated in the admin panel.' : $reason,
                );
            }

            return $house;
        }, 3);
    }
}
