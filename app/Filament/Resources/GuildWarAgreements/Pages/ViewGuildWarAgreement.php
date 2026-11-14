<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildWarAgreements\Pages;

use App\Filament\Resources\GuildWarAgreements\GuildWarAgreementResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

/** @SuppressWarnings("PHPMD.StaticAccess") Filament resource action factories only. */
final class ViewGuildWarAgreement extends ViewRecord
{
    protected static string $resource = GuildWarAgreementResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [GuildWarAgreementResource::endAction(), GuildWarAgreementResource::removeAction()];
    }
}
