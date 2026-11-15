<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars\Pages;

use App\Filament\Resources\GameGuildWars\GameGuildWarResource;
use App\Filament\Resources\GuildWarAgreements\GuildWarAgreementResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameGuildWar extends ViewRecord
{
    protected static string $resource = GameGuildWarResource::class;

    /**
     * @return array<Action> The same permission-checked modal used on the linked agreement.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Shared Filament action factory, not application orchestration.
     */
    protected function getHeaderActions(): array
    {
        return [GuildWarAgreementResource::endAction()];
    }
}
