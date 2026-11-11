<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuilds\GuildAvatarActions;
use App\Filament\Resources\GameGuilds\GuildLifecycleActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameGuild extends ViewRecord
{
    protected static string $resource = GameGuildResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        return [...GuildLifecycleActions::make(), EditAction::make(), ...GuildAvatarActions::make()];
    }
}
