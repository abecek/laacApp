<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class FileSize
{
    private const array BYTES_PER_UNIT = [
        'TiB' => 1_099_511_627_776,
        'TB' => 1_000_000_000_000,
        'GiB' => 1_073_741_824,
        'GB' => 1_000_000_000,
        'MiB' => 1_048_576,
        'MB' => 1_000_000,
        'KiB' => 1_024,
        'KB' => 1_000,
        'B' => 1,
    ];

    /** @throws InvalidArgumentException If the size is invalid or outside the permitted range. */
    public static function parse(mixed $value, int $minimum = 1, int $maximum = PHP_INT_MAX): int
    {
        if ((! is_int($value) && ! is_string($value))
            || preg_match('/^([+]?[1-9][0-9]*)[ \t]*(B|[KMGT]I?B)?$/iD', trim((string) $value), $size) !== 1) {
            throw new InvalidArgumentException('Enter a positive whole size, such as 256KiB or 4MB.');
        }

        $unit = $size[2] ?? 'B';
        $unit = match (strlen($unit)) {
            3 => strtoupper($unit[0]).'iB',
            default => strtoupper($unit),
        };
        $multiplier = self::BYTES_PER_UNIT[$unit];
        $amount = filter_var($size[1], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => intdiv($maximum, $multiplier)],
        ]);
        if ($amount === false || $amount * $multiplier < $minimum) {
            $limit = $maximum === PHP_INT_MAX ? self::compact($minimum).' or greater'
                : self::compact($minimum).' to '.self::compact($maximum);

            throw new InvalidArgumentException('Enter a size in the range '.$limit.'.');
        }

        return $amount * $multiplier;
    }

    public static function compact(int $bytes): string
    {
        foreach (self::BYTES_PER_UNIT as $unit => $multiplier) {
            if ($bytes >= $multiplier && $bytes % $multiplier === 0) {
                return intdiv($bytes, $multiplier).$unit;
            }
        }

        return $bytes.'B';
    }
}
