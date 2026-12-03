<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Filament\Resources\PointPayments\PointPaymentResource;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class PointPaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'pointPayments';

    protected static ?string $relatedResource = PointPaymentResource::class;

    protected static ?string $title = 'Point Payments';

    /** Require the same access when Livewire loads the relation directly. */
    public function mount(): void
    {
        abort_unless(self::canViewForRecord($this->getOwnerRecord(), $this->pageClass ?? self::class), 403);

        parent::mount();
    }

    public function table(Table $table): Table
    {
        $table->getFilter('buyer_id')?->hidden();

        return $table;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User
            && is_a($pageClass, ViewPublicUser::class, true)
            && PublicUserResource::canView($ownerRecord)
            && PointPaymentResource::canViewAny();
    }
}
