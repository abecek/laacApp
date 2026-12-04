<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Application\GameGuild\Settings\ManageGuildSettings;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuilds\GuildAvatarActions;
use App\Filament\Resources\GameGuilds\GuildLifecycleActions;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * This thin Filament adapter documents delegated settings exceptions, which also count toward coupling.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class EditGameGuild extends EditRecord
{
    protected static string $resource = GameGuildResource::class;

    /**
     * Place record-management controls above, but outside, the settings form so modals never nest forms.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function getFormContentComponent(): Component
    {
        return Group::make([
            Actions::make([
                ...GuildAvatarActions::make(),
                ...array_filter(GuildLifecycleActions::make(),
                    fn (Action $action): bool => $action->getName() === 'transferLeadership'),
            ])->key('guild-management-actions'),
            parent::getFormContentComponent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException If current admin permission no longer permits the edit.
     * @throws ValidationException If settings or the mandatory audit reason are invalid.
     * @throws InvalidArgumentException If configured description limits exceed storage bounds.
     * @throws ModelNotFoundException If the guild disappears before its lock is acquired.
     * @throws QueryException If settings/audit cannot be persisted.
     * @throws JsonEncodingException If the settings audit cannot be serialized by Eloquent.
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
