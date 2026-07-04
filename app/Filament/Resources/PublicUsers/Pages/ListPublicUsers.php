<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\Pages;

use App\Filament\Resources\PublicUsers\PublicUserResource;
use Filament\Resources\Pages\ListRecords;

class ListPublicUsers extends ListRecords
{
    protected static string $resource = PublicUserResource::class;
}
