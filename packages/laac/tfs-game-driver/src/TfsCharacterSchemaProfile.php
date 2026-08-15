<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

final class TfsCharacterSchemaProfile
{
    public const string NEKIRO_1586 = 'nekiro-1.5-8.6';

    /** @return list<string> */
    public static function requiredColumns(): array
    {
        return [
            'id',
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
}
