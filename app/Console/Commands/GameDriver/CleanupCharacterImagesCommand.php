<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameCharacter\Images\CleanupCharacterImages;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;

final class CleanupCharacterImagesCommand extends Command
{
    protected $signature = 'game:characters:cleanup-images';

    protected $description = 'Remove old staged, replaced or deleted-character image files from private storage';

    /**
     * Run the bounded private-file cleanup independently of the feature's public enablement.
     *
     * @throws QueryException If cleanup metadata is unavailable.
     * @throws FilesystemException If the private storage driver throws on cleanup.
     */
    public function handle(CleanupCharacterImages $cleanup): int
    {
        $failed = $cleanup->run();
        $this->components->info('Character image cleanup completed. Failed removals remain retryable.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
