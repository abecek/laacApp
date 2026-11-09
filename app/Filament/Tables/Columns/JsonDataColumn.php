<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use Filament\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;
use JsonException;

final class JsonDataColumn extends ViewColumn
{
    protected string $view = 'filament.tables.columns.json-data';

    /** Register lazy serialization; encoding failures occur when evaluating the cell, not while configuring it. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->state(
            /** @throws JsonException If persisted cell data cannot be encoded as valid JSON. */
            fn (Model $record): string => json_encode($record->getAttribute($this->getName()),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }
}
