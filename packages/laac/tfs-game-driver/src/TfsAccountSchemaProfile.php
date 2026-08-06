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

    public static function configured(string $profile): self
    {
        return self::tryFrom($profile) ?? throw new GameAccountOperationException(
            GameAccountFailureCategory::ConfigurationInvalid,
            'The configured TFS account schema profile is not supported.',
        );
    }
}
