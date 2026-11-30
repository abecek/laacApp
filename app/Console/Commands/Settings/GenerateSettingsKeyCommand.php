<?php

declare(strict_types=1);

namespace App\Console\Commands\Settings;

use App\Application\Settings\SettingCipher;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class GenerateSettingsKeyCommand extends Command
{
    protected $signature = 'settings:key:generate';

    protected $description = 'Generate a new base64 encryption key for application settings';

    public function handle(SettingCipher $cipher): int
    {
        $this->output->writeln($cipher->newKey(), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
