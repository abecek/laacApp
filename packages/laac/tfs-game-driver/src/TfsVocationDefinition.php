<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

/** Preserve one source vocation and its XML-declared root without assuming conventional TFS identifiers. */
final readonly class TfsVocationDefinition
{
    public function __construct(
        public string $key,
        public string $name,
        public string $groupKey,
        public string $groupName,
    ) {}
}
