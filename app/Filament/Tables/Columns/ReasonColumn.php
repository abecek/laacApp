<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ReasonColumn extends TextColumn
{
    public const int PREVIEW_LENGTH = 50;

    /** Keep reason previews uniform without changing persisted values or enabling HTML in tooltips. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->limit(self::PREVIEW_LENGTH)->wrap()
            ->formatStateUsing(fn (mixed $state): ?string => self::plainText($state))
            ->tooltip(fn (): ?string => $this->fullTextTooltip());
    }

    /** Use the same Unicode-aware truncation rule as TextColumn, including wide characters and line breaks. */
    private function fullTextTooltip(): ?string
    {
        $text = self::plainText($this->getState());

        return $text !== null && Str::limit($text, self::PREVIEW_LENGTH) !== $text ? $text : null;
    }

    /** Preserve enum-based conflict reasons as plain text while leaving missing values to the placeholder. */
    private static function plainText(mixed $state): ?string
    {
        if ($state instanceof BackedEnum) {
            return (string) $state->value;
        }

        return is_string($state) ? $state : null;
    }
}
