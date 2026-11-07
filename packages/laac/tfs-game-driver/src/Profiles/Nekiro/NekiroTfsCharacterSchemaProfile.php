<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use Laac\TfsGameDriver\Contracts\TfsAccountVisibilityProfileInterface as AccountVisibility;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface as CharacterSchema;

/** Define the verified Nekiro 1.5/8.6 players schema and its public value semantics. */
final readonly class NekiroTfsCharacterSchemaProfile implements AccountVisibility, CharacterSchema
{
    public const string KEY = 'nekiro-1.5-8.6';

    /** Standard Nekiro groups without staff access. */
    public const array DEFAULT_PUBLIC_GROUP_IDS = [1, 2, 3];

    public function accountTypeColumn(): string
    {
        return 'type';
    }

    public function publicAccountType(int $type): bool
    {
        return in_array($type, [1, 2, 3], true);
    }

    public function requiredColumns(): array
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
    public function readColumns(): array
    {
        return $this->requiredColumns();
    }

    /** Combine every verified Nekiro source-visibility marker. */
    public function isVisible(object $row): bool
    {
        return (int) ($row->deleted ?? 0) === 0
            && (int) ($row->deletion ?? 0) === 0
            && (int) ($row->hide_char ?? 0) === 0;
    }

    /** Treat every group outside the profile-owned public allowlist as staff. */
    public function isPrivileged(int $groupId): bool
    {
        return ! in_array($groupId, self::DEFAULT_PUBLIC_GROUP_IDS, true);
    }

    /** Normalize Nekiro's numeric sex values into the driver-neutral read-model vocabulary. */
    public function sexKey(int $sex): string
    {
        return match ($sex) {
            0 => 'female',
            1 => 'male',
            default => 'unknown',
        };
    }
}
