<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameAccountReconstructions\Pages;

use App\Filament\Resources\GameAccountReconstructions\GameAccountReconstructionResource;
use Filament\Resources\Pages\ListRecords;

class ListGameAccountReconstructions extends ListRecords
{
    protected static string $resource = GameAccountReconstructionResource::class;
}
