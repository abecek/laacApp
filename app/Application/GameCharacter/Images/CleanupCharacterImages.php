<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Models\GameDriver\CharacterProfileImage;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use Throwable;

final readonly class CleanupCharacterImages
{
    public function __construct(
        private Factory $files,
        private DatabaseManager $database,
    ) {}

    /**
     * Bound each run to 100 retired files; recheck attachment under the same lock used by upload publication.
     *
     * @return int Number of failed file removals retained for retry.
     *
     * @throws QueryException If cleanup metadata cannot be read or committed.
     * @throws FilesystemException|Throwable If the configured storage throws instead of returning failure.
     */
    public function run(): int
    {
        $cutoff = now()->subSeconds(max(3600, (int) config('character-images.cleanup_grace_seconds')));
        $ids = CharacterProfileImage::query()->where(fn ($query) => $query->whereNull('game_character_id')
            ->orWhereNotExists(fn ($character) => $character->selectRaw('1')->from('game_characters')
                ->whereColumn('game_characters.id', 'character_profile_images.game_character_id')))
            ->where('updated_at', '<=', $cutoff)->orderBy('updated_at')->limit(100)->pluck('id');
        $failed = 0;
        foreach ($ids as $id) {
            $failed += $this->removeRetired($id) ? 0 : 1;
        }

        return $failed;
    }

    /**
     * Retry filesystem failures later; never remove an attached image or unvalidated storage path.
     *
     * @throws QueryException If attachment checks or metadata removal fail.
     * @throws FilesystemException|Throwable If the private disk cannot perform the removal.
     */
    private function removeRetired(string $id): bool
    {
        return $this->database->connection('app')->transaction(function () use ($id): bool {
            $image = CharacterProfileImage::query()->whereKey($id)->lockForUpdate()->first();
            if ($image === null || ($image->game_character_id !== null
                && GameCharacter::query()->whereKey($image->game_character_id)->exists())) {
                return true;
            }
            if (! preg_match('~^character-images/[0-9A-HJKMNP-TV-Z]{26}\.(png|jpg|webp)$~D', $image->path)
                || ! $this->files->disk($image->disk)->delete($image->path)) {
                return false;
            }
            $image->delete();

            return true;
        });
    }
}
