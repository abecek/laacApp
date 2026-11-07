<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

final readonly class CharacterCreationDiagnosticData
{
    /**
     * @param  list<string>  $issues  Safe operator-facing messages, never raw source errors or file contents.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function __construct(
        public string $mode,
        public int $templateCount,
        public array $issues = [],
        public bool $databaseChecked = false,
    ) {}
}
