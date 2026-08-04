<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameSchemaValidationResultData;

interface GameDriverSchemaInspectorInterface
{
    public function inspectGameSchema(): GameSchemaValidationResultData;
}
