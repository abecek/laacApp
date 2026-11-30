<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class Duration
{
    private const array SECONDS = ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400];

    /** Format a duration in the largest supported unit that represents it exactly. */
    public static function compact(int $amount, string $unit): string
    {
        if ($amount !== 0) {
            $base = self::SECONDS[$unit];
            foreach (array_reverse(self::SECONDS, preserve_keys: true) as $candidate => $seconds) {
                if ($seconds > $base && ($amount % intdiv($seconds, $base)) === 0) {
                    return intdiv($amount, intdiv($seconds, $base)).$candidate;
                }
            }
        }

        return $amount.$unit;
    }

    /**
     * Convert a whole duration to its consumer's unit without rounding.
     *
     * @throws InvalidArgumentException If the syntax, conversion or range is invalid.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public static function inUnit(
        mixed $value,
        string $unit,
        int $minimum,
        int $maximum,
        bool $requireUnit = false,
    ): int {
        [$amount, $inputUnit] = self::parse($value, $requireUnit ? null : $unit);
        $factor = self::SECONDS[$inputUnit];
        $outputFactor = self::SECONDS[$unit];
        $amount = filter_var(ltrim($amount, '0') ?: '0', FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => intdiv(PHP_INT_MAX, $factor)]]);
        if ($amount === false || ($amount * $factor) % $outputFactor !== 0) {
            throw new InvalidArgumentException('The duration must fit the unit used by this setting.');
        }

        $amount = intdiv($amount * $factor, $outputFactor);
        if ($amount < $minimum || $amount > $maximum) {
            throw new InvalidArgumentException("Enter a duration between $minimum$unit and $maximum$unit.");
        }

        return $amount;
    }

    /**
     * @return array{string, string}
     *
     * @throws InvalidArgumentException If the input lacks a supported duration or required unit.
     */
    private static function parse(mixed $value, ?string $fallbackUnit): array
    {
        $text = is_int($value) || is_string($value) ? trim((string) $value) : '';
        if (preg_match('/^([0-9]+)[ \t]*([smhd])?$/iD', $text, $parts) !== 1) {
            throw new InvalidArgumentException('Enter a whole duration such as 30d, 2h or 5m.');
        }

        $unit = $parts[2] ?? $fallbackUnit;
        if ($unit === null) {
            throw new InvalidArgumentException('Include a duration unit, such as s, m, h or d.');
        }

        return [$parts[1], strtolower($unit)];
    }
}
