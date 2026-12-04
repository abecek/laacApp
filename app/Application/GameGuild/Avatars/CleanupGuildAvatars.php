<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Avatars;

use App\Models\GameGuild\GuildImageFile;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use PDOException;
use Throwable;

final readonly class CleanupGuildAvatars
{
    public function __construct(
        private Factory $files,
        private DatabaseManager $database,
    ) {}

    /**
     * Retain staged/retired metadata on filesystem failure; physical guild removal is a future minor milestone.
     *
     * @return int Number of retryable file removals that failed.
     *
     * @throws QueryException If cleanup metadata cannot be locked or deleted.
     * @throws FilesystemException If the private disk throws instead of returning failure.
     * @throws PDOException If beginning, committing or rolling back cleanup fails outside a query.
     * @throws Throwable If a transaction lifecycle listener or storage extension propagates another failure.
     */
    public function run(): int
    {
        $ids = GuildImageFile::query()->whereNull('guild_id')->where('updated_at', '<=', now()->subHour())
            ->orderBy('updated_at')->limit(100)->pluck('id');
        $failed = 0;
        foreach ($ids as $id) {
            $removed = $this->database->connection('app')->transaction(function () use ($id): bool {
                $image = GuildImageFile::query()->whereKey($id)->lockForUpdate()->first();
                if ($image === null || $image->guild_id !== null) {
                    return true;
                }
                if (! preg_match('~^guild-images/[0-9A-HJKMNP-TV-Z]{26}\.png$~D', $image->path)
                    || ! $this->files->disk('local')->delete($image->path)) {
                    return false;
                }
                $image->delete();

                return true;
            });
            $failed += $removed ? 0 : 1;
        }

        return $failed;
    }
}
