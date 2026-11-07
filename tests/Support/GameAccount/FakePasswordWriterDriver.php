<?php

declare(strict_types=1);

namespace Tests\Support\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;

final class FakePasswordWriterDriver implements GameAccountPasswordUpdaterInterface, GameDriverInterface
{
    /** @var list<GameAccountPasswordChangeRequest> */
    public array $passwordWrites = [];

    public ?GameAccountFailureCategory $failWith = null;

    public function __construct(
        private readonly string $key = 'fake-writer',
        private readonly string $profile = 'fake-v1',
    ) {}

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: $this->key,
            name: 'Fake password writer driver',
            packageName: 'built-in',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: $this->profile,
            capabilities: [GameDriverCapability::AccountPasswordChange],
        );
    }

    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void
    {
        if ($this->failWith !== null) {
            throw new GameAccountOperationException($this->failWith, 'The fake engine rejected the write.');
        }

        $this->passwordWrites[] = $request;
    }
}
