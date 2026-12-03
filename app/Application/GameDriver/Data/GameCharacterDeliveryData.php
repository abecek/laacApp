<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

final readonly class GameCharacterDeliveryData
{
    public function __construct(public int $townId, public ?string $townName, public int $level) {}
}
