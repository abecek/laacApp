<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Models\GameBan\GameAccountBanOperation;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GameBanIssuerLink
{
    /**
     * Preserve the historical label but never link to a deleted or unauthorized administrator.
     *
     * @throws QueryException If the related administrator or viewer permissions cannot be read.
     */
    public static function forOperation(?GameAccountBanOperation $operation): ?string
    {
        $admin = $operation?->admin;

        return $admin !== null && AdminUserResource::canView($admin)
            ? AdminUserResource::getUrl('view', ['record' => $admin]) : null;
    }
}
