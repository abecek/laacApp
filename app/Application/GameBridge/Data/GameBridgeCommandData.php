<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Data;

/** Immutable serialized bytes and identity retained across timeout/restart retries. */
final readonly class GameBridgeCommandData
{
    public function __construct(
        public string $id,
        public string $server,
        public string $profile,
        public string $operation,
        public string $payload,
        public string $hash,
        public int $createdAt,
        public int $expiresAt,
    ) {}
}
