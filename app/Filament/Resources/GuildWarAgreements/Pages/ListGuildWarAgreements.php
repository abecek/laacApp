<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildWarAgreements\Pages;

use App\Filament\Resources\GuildWarAgreements\GuildWarAgreementResource;
use Filament\Resources\Pages\ListRecords;

final class ListGuildWarAgreements extends ListRecords
{
    protected static string $resource = GuildWarAgreementResource::class;
}
