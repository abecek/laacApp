<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

final class TfsCharacterSchemaProfile
{
    public const string NEKIRO_1586 = 'nekiro-1.5-8.6';

    /** Standard Nekiro groups without staff access. */
    public const array DEFAULT_PUBLIC_GROUP_IDS = [1, 2, 3];

    /** @return list<string> */
    public static function requiredColumns(): array
    {
        return [
            'id',
            'group_id',
            'account_id',
            'name',
            'level',
            'experience',
            'vocation',
            'sex',
            'lastlogin',
            'lastlogout',
            'deleted',
            'deletion',
            'hide_char',
        ];
    }

    /** Return the exact allowlist used by the read-only character sweep. */
    public static function readColumns(): array
    {
        return self::requiredColumns();
    }

    /** Treat every group outside the profile-owned public allowlist as staff. */
    public static function isPrivileged(int $groupId): bool
    {
        return ! in_array($groupId, self::DEFAULT_PUBLIC_GROUP_IDS, true);
    }

    /** Normalize Nekiro's numeric sex values into the driver-neutral read-model vocabulary. */
    public static function sexKey(int $sex): string
    {
        return match ($sex) {
            0 => 'female',
            1 => 'male',
            default => 'unknown',
        };
    }
}
