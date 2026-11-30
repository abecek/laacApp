<?php

declare(strict_types=1);

namespace App\Application\Settings;

final readonly class SettingsChangeSet
{
    /**
     * @param  array<string, string|null>  $changes  Raw values. Null removes an override.
     * @param  list<string>  $warnings
     * @param  array<string, list<string>>  $notices
     */
    public function __construct(
        public int $revision,
        public array $changes,
        public array $warnings,
        public array $notices = [],
    ) {}
}
