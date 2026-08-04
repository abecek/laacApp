<?php

declare(strict_types=1);

namespace App\Domain\GameDriver\Contracts;

use App\Domain\GameDriver\GameDriverDescriptor;

interface GameDriverInterface
{
    public function descriptor(): GameDriverDescriptor;
}
