<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use Filament\Tables\Columns\TextColumn;

final class CopyableIdentifierColumn extends TextColumn
{
    protected string $view = 'filament.tables.columns.copyable-identifier';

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
