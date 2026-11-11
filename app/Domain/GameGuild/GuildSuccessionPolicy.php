<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

final readonly class GuildSuccessionPolicy
{
    /**
     * Unknown tenure of any eligible vice switches the whole pool to level ordering; online is not a tie-breaker.
     *
     * @param  list<array{id: string, level: int, joined_at: int|null, eligible: bool, online?: bool}>  $candidates
     */
    public function select(array $candidates): ?string
    {
        $candidates = array_values(array_filter($candidates, static fn (array $row): bool => $row['eligible']));
        $known = ! in_array(null, array_column($candidates, 'joined_at'), true);
        usort($candidates, static function (array $left, array $right) use ($known): int {
            return ($known ? $left['joined_at'] <=> $right['joined_at'] : 0)
                ?: ($right['level'] <=> $left['level']) ?: ((int) $left['id'] <=> (int) $right['id']);
        });

        return $candidates[0]['id'] ?? null;
    }
}
