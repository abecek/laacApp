<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use Filament\Tables\Columns\TextColumn;

final class CopyableIdentifierColumn extends TextColumn
{
    protected string $view = 'filament.tables.columns.copyable-identifier';

    /**
     * Display a bridge identifier with a link only for operators who can open the journal.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Filament resource authorization and URL factory.
     */
    public static function bridgeCommand(string $name = 'bridge_operation_id'): self
    {
        return self::make($name)->label('Bridge command')
            ->url(fn (?string $state): ?string => $state !== null && GameBridgeOperationResource::canViewAny()
                ? GameBridgeOperationResource::getUrl('index', ['search' => $state])
                : null);
    }

    /** Keep the full clipboard value separate from its preview and avoid nesting a button inside a cell link. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->limit(12)
            ->copyable()
            ->copyableState(fn (?string $state): ?string => $state)
            ->disabledClick();
    }
}
