<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

/** Isolate character-table shape and value semantics that vary between TFS profiles. */
interface TfsCharacterSchemaProfileInterface
{
    /** @return list<string> */
    public function requiredColumns(): array;

    /** @return list<string> */
    public function readColumns(): array;

    public function isVisible(object $row): bool;

    public function isPrivileged(int $groupId): bool;

    public function sexKey(int $sex): string;
}
