<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\GameAccountFailureCategory;

enum TfsAccountSchemaProfile: string
{
    case Tfs04 = 'tfs-0.4';
    case Tfs142 = 'tfs-1.4.2';
    case Nekiro1586 = 'nekiro-1.5-8.6';
    case Tfs16 = 'tfs-1.6';

    private const int PERMANENT_PREMIUM_DAYS = 65535;

    private const int PERMANENT_PREMIUM_EXPIRY = 4294967295;

    /** Convert the native account entitlement to the expiry used by LAAC. */
    public function premiumEndsAt(object $row): ?int
    {
        if ($this !== self::Tfs04) {
            return isset($row->premium_ends_at) ? (int) $row->premium_ends_at : null;
        }

        $days = (int) $row->premdays;
        if ($days === self::PERMANENT_PREMIUM_DAYS) {
            return self::PERMANENT_PREMIUM_EXPIRY;
        }
        if ($days === 0) {
            return 0;
        }

        // TFS starts counting unused days on the first login.
        $boundary = (int) $row->lastday;

        return ($boundary ?: time()) + $days * 86400;
    }

    /** @return list<string> */
    public function requiredColumns(): array
    {
        return match ($this) {
            self::Tfs04 => [
                'id', 'name', 'password', 'premdays', 'lastday', 'email', 'key', 'blocked', 'warnings', 'group_id',
            ],
            self::Tfs142, self::Nekiro1586, self::Tfs16 => [
                'id', 'name', 'password', 'secret', 'type', 'premium_ends_at', 'email', 'creation',
            ],
        };
    }

    public function includesCreationTimestamp(): bool
    {
        return $this !== self::Tfs04;
    }

    /**
     * Name the account column that carries the engine's own account-level privilege value.
     *
     * TFS 0.4 keeps it in `group_id`; the 1.x family renamed it to `type`. Verified against all four
     * supported schema dumps, where the column is `NOT NULL DEFAULT 1` in every case.
     */
    public function privilegeColumn(): string
    {
        return match ($this) {
            self::Tfs04 => 'group_id',
            self::Tfs142, self::Nekiro1586, self::Tfs16 => 'type',
        };
    }

    /**
     * Decide whether an account-level privilege value means "administrative or technical".
     *
     * Nekiro's account types 2 and 3 are tutor roles; administrative restrictions start at Gamemaster (4).
     * Keep the conservative baseline for profiles whose role semantics have not been verified.
     *
     * Known limitation for `tfs-0.4`: several 0.4 forks grant game-master powers through
     * `players.group_id` and leave the account row at 1, so account-level detection is necessarily
     * incomplete there. It is a safe default, not a guarantee that no privileged account is missed.
     */
    public function isPrivileged(int $privilegeValue): bool
    {
        return match ($this) {
            self::Nekiro1586 => $privilegeValue >= 4,
            default => $privilegeValue > 1,
        };
    }

    /**
     * List the only columns an import sweep may read.
     *
     * Credential columns such as `password` and `secret` are deliberately excluded: enumeration is a
     * read-only identity operation and must never pull engine credential material into LAAC.
     *
     * @return list<string>
     */
    public function importColumns(): array
    {
        return ['id', 'name', 'email', $this->privilegeColumn()];
    }

    public static function configured(string $profile): self
    {
        return self::tryFrom($profile) ?? throw new GameAccountOperationException(
            GameAccountFailureCategory::ConfigurationInvalid,
            'The configured TFS account schema profile is not supported.',
        );
    }
}
