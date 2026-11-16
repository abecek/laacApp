<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Application\GameHouse\ManageHouseMetadata;
use App\Filament\Resources\GameHouses\GameHouseResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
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
     * @throws AuthorizationException If the current admin loses metadata-management access.
     * @throws ValidationException If house type or audit reason is invalid.
     * @throws ModelNotFoundException If the source-scoped house is no longer current.
     * @throws QueryException If metadata/audit persistence fails.
     * @throws JsonException If audit data cannot be encoded.
     * @throws PDOException If the metadata transaction cannot begin, commit or roll back.
     * @throws Throwable If a model or transaction lifecycle listener propagates another failure.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ManageHouseMetadata::class)->update((int) $record->getKey(),
            (string) $data['local_type'], (string) $data['reason']);
    }
}
