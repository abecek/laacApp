<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\GameDriver\Contracts\GameDriverInterface;
use Laac\ExampleGameDriver\ExampleGameDriver;
use Tests\Contracts\GameDriver\GameDriverContractTestCase;

class ExampleGameDriverContractTest extends GameDriverContractTestCase
{
    protected function driver(): GameDriverInterface
    {
        return new ExampleGameDriver('example-v1');
    }
}
