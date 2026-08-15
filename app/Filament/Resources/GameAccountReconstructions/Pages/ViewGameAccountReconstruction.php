<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameAccountReconstructions\Pages;

use App\Filament\Resources\GameAccountReconstructions\GameAccountReconstructionResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewGameAccountReconstruction extends ViewRecord
{
    protected static string $resource = GameAccountReconstructionResource::class;

    /**
     * @return array<Action>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            GameAccountReconstructionResource::resendAction(),
            GameAccountReconstructionResource::revokeAction(),
        ];
    }
}
