<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterSkillData;
use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use RuntimeException;

final class FakeCharacterCreator implements GameCharacterCreatorInterface, GameDriverInterface
{
    public int $writes = 0;

    public bool $failRead = false;

    public bool $uncertainWrite = false;

    /** @var list<GameCharacterData> */
    public array $characters = [];

    /** @var list<string> */
    public array $readAccounts = [];

    /** @var array<string, list<GameCharacterData>> */
    public array $accountCharacters = [];

    /** @var list<string> */
    public array $failingAccounts = [];

    /** @var array<string, GameCharacterTemplateData> */
    public array $templates;

    public function __construct()
    {
        $this->templates = ['rook' => new GameCharacterTemplateData('Rook')];
    }

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor('creator', 'Creator', 'built-in', '1', 1, 'test',
            [GameDriverCapability::CharacterCreate]);
    }

    public function characterTemplates(): array
    {
        return $this->templates;
    }

    public function createCharacter(string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string
    {
        $owned = array_filter($this->characters,
            static fn (GameCharacterData $character): bool => $character->externalAccountId === $accountId);
        if (count($owned) >= $maximum) {
            throw new CharacterLimitReachedException($maximum);
        }
        $this->writes++;
        $id = (string) $this->writes;
        $this->characters[] = new GameCharacterData($id, $accountId, $name, 1, '0', '0',
            $sex === 1 ? 'male' : 'female', true, vocationName: 'None',
            skills: [new GameCharacterSkillData('shielding', 10, '0')]);
        if ($this->uncertainWrite) {
            throw new RuntimeException('Unknown source commit.');
        }

        return $id;
    }

    public function readAccountCharacters(string $accountId): array
    {
        $this->readAccounts[] = $accountId;
        if ($this->failRead || in_array($accountId, $this->failingAccounts, true)) {
            throw new RuntimeException('Source read failed.');
        }

        return $this->accountCharacters[$accountId] ?? $this->characters;
    }
}
