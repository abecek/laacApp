<?php

declare(strict_types=1);

namespace App\Console\Commands\Settings;

use App\Application\Settings\SettingsEditor;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class ResetSettingCommand extends Command
{
    protected $signature = 'settings:reset {key : Managed setting key} {--force : Reset without prompting}';

    protected $description = 'Remove one database settings override and restore its inherited value';

    public function handle(SettingsEditor $settings): int
    {
        $key = (string) $this->argument('key');
        if (! $this->option('force') && ! $this->confirm("Remove the database override for $key?")) {
            return self::FAILURE;
        }

        try {
            $changed = $settings->recover($key);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($changed ? 'Inherited setting restored.' : 'The setting already inherits its value.');

        return self::SUCCESS;
    }
}
