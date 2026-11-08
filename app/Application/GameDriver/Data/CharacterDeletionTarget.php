<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

/** Immutable ownership and source-incarnation boundary, retained independently of local character removal. */
final readonly class CharacterDeletionTarget
{
    public function __construct(
        public string $accountId,
        public string $accountName,
        public string $email,
        public string $characterId,
        public string $characterName,
        public int $marker,
        public string $fingerprint = '',
    ) {}
}
