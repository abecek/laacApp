<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverDescriptor;

final class NullGameDriver implements GameDriverInterface
{
    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: 'null',
            name: 'Disabled game integration',
            packageName: 'built-in',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: 'none',
            capabilities: [],
        );
    }
}
