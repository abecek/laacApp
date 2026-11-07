<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterTemplateData;
use Illuminate\Database\Connection;
use JsonException;
use RuntimeException;

interface TfsCharacterCreatorInterface
{
    /**
     * @return array<string, GameCharacterTemplateData> Presentation from approved config, without source reads.
     *
     * @throws JsonException If the private JSON document cannot be parsed.
     * @throws RuntimeException If starter definitions or public presentation are invalid.
     */
    public function choices(): array;

    public function create(Connection $connection, string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string;
}
