<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Domain\GameCharacter\CharacterCreationRejectedException;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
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

    /**
     * Create the source character and equipment atomically after authoritative account checks.
     *
     * @throws CharacterCreationRejectedException If source guards reject creation before commit.
     * @throws CharacterLimitReachedException If all configured character slots are occupied.
     * @throws QueryException If a source statement or commit cannot be confirmed.
     * @throws JsonException If the configured starter document cannot be parsed.
     * @throws ValidationException If profile starting values are invalid.
     * @throws RuntimeException If configured starter data or guarded writes cannot be confirmed.
     */
    public function create(Connection $connection, string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string;
}
