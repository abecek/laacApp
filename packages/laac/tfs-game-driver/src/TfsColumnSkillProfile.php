<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterSkillData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use InvalidArgumentException;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;

/** Reusable adapter for TFS variants storing skill values/progress directly in the players row. */
final readonly class TfsColumnSkillProfile implements TfsCharacterSkillProfileInterface
{
    /** @param array<string, array{string, string|null}> $columns Trusted profile-owned mappings only. */
    public function __construct(private array $columns)
    {
        foreach ($columns as $key => [$value, $progress]) {
            if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1 || $key === 'level'
                || preg_match('/^[a-z][a-z0-9_]*$/', $value) !== 1
                || ($progress !== null && preg_match('/^[a-z][a-z0-9_]*$/', $progress) !== 1)) {
                throw new InvalidArgumentException('Invalid trusted TFS skill column mapping.');
            }
        }
    }

    public function readColumns(): array
    {
        $columns = [];
        foreach ($this->columns as [$value, $progress]) {
            $columns[] = $value;
            if ($progress !== null) {
                $columns[] = $progress;
            }
        }

        return array_values(array_unique($columns));
    }

    /** Missing/malformed source values fail validation instead of being silently cast to zero. */
    public function skills(object $row): array
    {
        $skills = [];
        foreach ($this->columns as $key => [$valueColumn, $progressColumn]) {
            $value = filter_var($row->{$valueColumn} ?? null, FILTER_VALIDATE_INT);
            $progress = $progressColumn === null ? null : (string) ($row->{$progressColumn} ?? '');
            if (! is_int($value) || $value < 0 || $value > 4_294_967_295
                || ($progress !== null && preg_match('/^(0|[1-9][0-9]{0,38})$/', $progress) !== 1)) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible, 'The TFS source returned an invalid skill value.',
                );
            }
            $skills[] = new GameCharacterSkillData($key, $value, $progress);
        }

        return $skills;
    }
}
