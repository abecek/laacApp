<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;

final readonly class LegacyCharacterSchema extends NekiroTfsCharacterSchemaProfile
{
    public function requiredColumns(): array
    {
        return [...array_diff(parent::requiredColumns(), ['deletion']), 'deleted', 'world_id', 'promotion'];
    }

    public function isVisible(object $row): bool
    {
        return (int) ($row->deleted ?? 0) === 0;
    }

    public function isPrivileged(int $groupId): bool
    {
        return $groupId !== 1;
    }

    public function publicAccountType(int $type): bool
    {
        return $type === 1;
    }

    public function accountTypeColumn(): string
    {
        return 'group_id';
    }
}
