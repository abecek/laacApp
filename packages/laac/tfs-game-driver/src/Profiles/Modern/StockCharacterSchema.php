<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Modern;

use Laac\TfsGameDriver\Contracts\TfsAccountVisibilityProfileInterface as AccountVisibility;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface as CharacterSchema;

/** Character columns and visibility shared by the shipped stock TFS 1.x profiles. */
readonly class StockCharacterSchema implements AccountVisibility, CharacterSchema
{
    /** Standard TFS groups without staff access. */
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
            'deletion',
        ];
    }

    /** Return the exact allowlist used by the read-only character sweep. */
    public function readColumns(): array
    {
        return $this->requiredColumns();
    }

    /** TFS excludes characters with a nonzero deletion timestamp at login. */
    public function isVisible(object $row): bool
    {
        return (int) ($row->deletion ?? 0) === 0;
    }

    /** Treat every group outside the profile-owned public allowlist as staff. */
    public function isPrivileged(int $groupId): bool
    {
        return ! in_array($groupId, self::DEFAULT_PUBLIC_GROUP_IDS, true);
    }

    /** Normalize TFS numeric sex values into the driver-neutral read-model vocabulary. */
    public function sexKey(int $sex): string
    {
        return match ($sex) {
            0 => 'female',
            1 => 'male',
            default => 'unknown',
        };
    }
}
