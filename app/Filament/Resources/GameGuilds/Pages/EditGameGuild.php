<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Application\GameGuild\ManageGuildSettings;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class EditGameGuild extends EditRecord
{
    protected static string $resource = GameGuildResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException If current admin permission no longer permits the edit.
     * @throws ValidationException If settings or the mandatory audit reason are invalid.
     * @throws ModelNotFoundException If the guild disappears before its lock is acquired.
     * @throws QueryException If settings/audit cannot be persisted.
     * @throws HttpException If guild lifecycle or source scope changes before persistence.
     * @throws PDOException If the settings transaction cannot begin, commit or roll back.
     * @throws Throwable If the settings action propagates a transaction lifecycle failure.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof GameGuild);
        $actor = Filament::auth()->user();
        assert($actor instanceof AdminUser);
        app(ManageGuildSettings::class)->updateAsAdmin($actor, $record, $data, (string) ($data['reason'] ?? ''));

        return $record->refresh();
    }
}
