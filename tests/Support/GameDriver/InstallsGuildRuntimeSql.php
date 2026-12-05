<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

trait InstallsGuildRuntimeSql
{
    /**
     * Install the shipped multi-routine SQL only in the caller's disposable MariaDB test schema.
     *
     * @throws QueryException If the test schema or shipped installer is incompatible.
     */
    private function installGuildRuntimeSql(Connection $source): void
    {
        foreach (['players', 'guilds', 'guild_ranks'] as $table) {
            $source->statement('ALTER TABLE '.$table." ADD COLUMN IF NOT EXISTS name VARCHAR(255) DEFAULT 'Test'");
        }
        $installer = (string) file_get_contents(base_path(
            'integrations/tfs/shared/tfs-1.x/sql/007_guild_runtime.sql',
        ));
        [$tables, $routines] = explode('DELIMITER $$', $installer);
        $source->unprepared($tables);
        foreach (explode('$$', str_replace('DELIMITER ;', '', $routines)) as $routine) {
            if (trim($routine) !== '') {
                $source->unprepared($routine);
            }
        }
    }
}
