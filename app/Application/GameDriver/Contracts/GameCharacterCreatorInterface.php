<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Domain\GameCharacter\CharacterCreationRejectedException;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use JsonException;
use RuntimeException;

interface GameCharacterCreatorInterface
{
    /**
     * @return array<string, GameCharacterTemplateData> Approved keys and public-only starter presentation.
     *
     * @throws RuntimeException If the operator's starter catalog or its presentation is invalid.
     * @throws JsonException If a driver uses a malformed JSON starter document.
     */
    public function characterTemplates(): array;

    /**
     * Create atomically, including equipment; never replay an earlier unknown commit as a new request.
     *
     * @throws CharacterCreationRejectedException If authoritative checks reject the request before commit.
     * @throws CharacterLimitReachedException If the source account already occupies the configured maximum.
     * @throws RuntimeException If configured creation or its commit cannot be confirmed.
     */
    public function createCharacter(string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string;

    /**
     * @return list<GameCharacterData> A complete bounded account read, including source-hidden characters.
     *
     * @throws RuntimeException If the complete account snapshot cannot be read/validated.
     */
    public function readAccountCharacters(string $accountId): array;
}
