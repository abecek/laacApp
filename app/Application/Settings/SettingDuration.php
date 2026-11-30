<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Support\Duration;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingDuration
{
    /** Preserve numeric storage when the duration stays in its base unit. */
    public static function compactStored(int $amount, string $unit): int|string
    {
        $compact = Duration::compact($amount, $unit);

        return str_ends_with($compact, $unit) ? $amount : $compact;
    }

    /** Compact the entries in a normalized comma-separated list. */
    public static function compactStoredList(string $value, string $unit): string
    {
        return implode(',', array_map(
            static fn (string $item): int|string => self::compactStored((int) $item, $unit),
            explode(',', $value),
        ));
    }

    /**
     * Store duration choices as comma-separated values in their base unit.
     *
     * @throws InvalidArgumentException If the list or one of its values is invalid.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public static function listInUnit(
        mixed $value,
        string $unit,
        int $minimum,
        int $maximum,
        bool $requireUnit = false,
    ): string {
        $values = is_string($value) ? explode(',', $value) : $value;
        if (! is_array($values) || ! array_is_list($values) || $values === [] || count($values) > 100) {
            throw new InvalidArgumentException('Enter a comma-separated list of durations.');
        }

        return implode(',', array_map(
            static fn (mixed $item): int => Duration::inUnit($item, $unit, $minimum, $maximum, $requireUnit),
            $values,
        ));
    }
}
