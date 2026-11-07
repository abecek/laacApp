<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

interface TfsCharacterCreationProfileInterface
{
    /** @return array<string, int|string|null> Safe starting values only, not identity or moderation state. */
    public function defaults(): array;

    /** Validate operator fields and normalize appearance for the requested sex. */
    public function playerValues(array $values, int $sex): array;
}
