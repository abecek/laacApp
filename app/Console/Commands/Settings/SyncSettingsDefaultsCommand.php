<?php

declare(strict_types=1);

namespace App\Console\Commands\Settings;

use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsSnapshot;
use App\Application\Settings\SettingValue;
use App\Infrastructure\Settings\SettingsStore;
use Illuminate\Console\Command;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SyncSettingsDefaultsCommand extends Command
{
    protected $signature = 'settings:sync-defaults';

    protected $description = 'Synchronize versioned LAAC settings defaults without changing administrator overrides';

    public function handle(SettingsStore $store, SettingsSnapshot $snapshot, SettingValue $values): int
    {
        $store->connection()->transaction(function () use ($store, $values): void {
            $revision = $store->lockRevision();
            $rows = [];
            foreach (SettingsDefinitions::all() as $definition) {
                $default = $values->forStorage($definition, $definition->default);
                $rows[] = ['key' => $definition->key, 'value' => json_encode($default, JSON_THROW_ON_ERROR)];
            }
            $defaults = $store->connection()->table(SettingsStore::DEFAULTS);
            $defaults->upsert($rows, ['key'], ['value']);
            $defaults->where('key', '<>', '__revision')->whereNotIn('key', array_column($rows, 'key'))->delete();
            $store->advanceRevision($revision);
        });
        $snapshot->clear();
        $this->info('LAAC settings defaults synchronized.');

        return self::SUCCESS;
    }
}
