<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\CharacterCreationDiagnosticData;
use RuntimeException;

/** @SuppressWarnings("PHPMD.LongClassName") */
interface GameCharacterCreationDiagnosticsInterface
{
    /**
     * Validate configured starters without creating players; source reads require explicit operator invocation.
     * The opt-in flag prevents local status rendering from accidentally contacting the source database.
     *
     * @throws RuntimeException If the configured source connection cannot be inspected.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function characterCreationDiagnostic(bool $checkDatabase = false): CharacterCreationDiagnosticData;
}
