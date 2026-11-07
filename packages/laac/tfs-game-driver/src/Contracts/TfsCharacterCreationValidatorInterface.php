<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Data\CharacterCreationDiagnosticData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

interface TfsCharacterCreationValidatorInterface
{
    /**
     * Validate starter configuration; an optional connection permits SELECT-only source checks.
     *
     * @throws QueryException If the source schema or starter data cannot be read.
     */
    public function inspect(?Connection $connection = null): CharacterCreationDiagnosticData;
}
