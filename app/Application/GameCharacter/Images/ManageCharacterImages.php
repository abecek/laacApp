<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Media\RasterImageCodec;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\CharacterProfileImage;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ManageCharacterImages
{
    public function __construct(
        private CharacterImageAccess $access,
        private CharacterImageConfiguration $configuration,
        private RasterImageCodec $codec,
        private DatabaseManager $database,
        private Factory $files,
        private RateLimiter $limiter,
        private AdminPermissionChecker $permissions,
    ) {}

    /**
     * Stage metadata/file first, then atomically replace the reference under user and character locks.
     *
     * @throws AuthorizationException If ownership/lifecycle changes before publication.
     * @throws ValidationException If file validation or mutation throttling rejects the upload.
     * @throws InvalidArgumentException If operator image settings are invalid.
     * @throws QueryException If staging or publication cannot be persisted.
     * @throws RuntimeException If private storage cannot confirm the sanitized file write.
     * @throws FilesystemException If the private storage adapter throws while writing.
     * @throws ModelNotFoundException|Throwable If the user, character or staged image disappears before publication.
     */
    public function upload(User $actor, int $characterId, string $kind, UploadedFile $file): void
    {
        [$character, $user] = $this->access->resolve($actor, $characterId);
        $this->throttle($user);
        $policy = $this->configuration->policy($kind);
        [$image, $mime, $width, $height] = $this->codec->decode($file, $policy);
        try {
            $contents = $this->codec->encode($image, $mime);
        } finally {
            imagedestroy($image);
        }
        if (strlen($contents) > $policy->maxBytes) {
            throw ValidationException::withMessages(['upload' => __('The image exceeds the allowed file size.')]);
        }
        $id = (string) Str::ulid();
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime];
        $staged = CharacterProfileImage::query()->create([
            ...$character->only(['server_key', 'driver_key', 'driver_profile',
                'external_character_id', 'external_account_id']),
            'id' => $id, 'user_id' => $user->id, 'kind' => $kind,
            'disk' => config('character-images.disk'),
            'path' => config('character-images.directory').'/'.$id.'.'.$extension,
            'mime_type' => $mime, 'width' => $width, 'height' => $height, 'size_bytes' => strlen($contents),
        ]);
        if (! $this->files->disk($staged->disk)->put($staged->path, $contents)) {
            throw new RuntimeException('The sanitized character image could not be stored.');
        }
        $this->database->connection('app')->transaction(function () use ($actor, $characterId, $staged): void {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            GameCharacter::query()->whereKey($characterId)->lockForUpdate()->firstOrFail();
            $staged = CharacterProfileImage::query()->whereKey($staged->id)->whereNull('game_character_id')
                ->lockForUpdate()->firstOrFail();
            [$current] = $this->access->resolve($actor, $characterId);
            foreach (['server_key', 'driver_key', 'driver_profile', 'external_character_id',
                'external_account_id'] as $key) {
                if ($current->getAttribute($key) !== $staged->getAttribute($key)) {
                    throw new AuthorizationException;
                }
            }
            $this->detach($current, $staged->kind);
            $staged->update(['game_character_id' => $current->id]);
            $this->audit($current, $staged->kind, 'upload', $staged->id, $actor->id, null);
        });
    }

    /**
     * Remove only the association; deferred cleanup also handles failures, replacements and hard-deleted characters.
     *
     * @throws AuthorizationException If this user cannot modify the character.
     * @throws ValidationException If the mutation rate is exceeded.
     * @throws InvalidArgumentException If image configuration/kind is invalid.
     * @throws QueryException If the association/audit cannot be committed.
     * @throws ModelNotFoundException|Throwable If the user or character disappears before removal.
     */
    public function remove(User $actor, int $characterId, string $kind): void
    {
        $this->configuration->validateKind($kind);
        $this->access->resolve($actor, $characterId);
        $this->throttle($actor);
        $this->database->connection('app')->transaction(function () use ($actor, $characterId, $kind): void {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            GameCharacter::query()->whereKey($characterId)->lockForUpdate()->firstOrFail();
            [$character] = $this->access->resolve($actor, $characterId);
            $imageId = $this->detach($character, $kind);
            $this->audit($character, $kind, 'remove', $imageId, $actor->id, null);
        });
    }

    /**
     * Moderation remains possible during a ban/deletion; it never changes game data or character visibility.
     *
     * @throws AuthorizationException If the admin lacks view/removal permissions.
     * @throws InvalidArgumentException If the requested image kind is invalid.
     * @throws QueryException If the removal/audit cannot be committed.
     * @throws ModelNotFoundException|Throwable If the character disappears before removal.
     */
    public function removeAsAdmin(AdminUser $actor, GameCharacter $character, string $kind): void
    {
        if (! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameCharactersImagesManage)) {
            throw new AuthorizationException;
        }
        $this->configuration->validateKind($kind);
        $this->database->connection('app')->transaction(function () use ($actor, $character, $kind): void {
            $current = GameCharacter::query()->whereKey($character->id)->lockForUpdate()->firstOrFail();
            $imageId = $this->detach($current, $kind);
            $this->audit($current, $kind, 'admin_remove', $imageId, null, $actor->id);
        });
    }

    /** @throws ValidationException If repeated mutations exceed the configured per-user limit. */
    private function throttle(User $user): void
    {
        $key = 'character-images:'.$user->id;
        if ($this->limiter->tooManyAttempts($key, $this->configuration->attempts())) {
            throw ValidationException::withMessages([
                'upload' => __('Too many image changes. Please try again later.'),
            ]);
        }
        $this->limiter->hit($key, 60);
    }

    /** @throws QueryException If current image references cannot be retired. */
    private function detach(GameCharacter $character, string $kind): ?string
    {
        $query = CharacterProfileImage::query()->where('game_character_id', $character->id)->where('kind', $kind);
        $id = $query->value('id');
        $query->update(['game_character_id' => null, 'updated_at' => now()]);

        return $id === null ? null : (string) $id;
    }

    /** @throws QueryException If the in-transaction image audit cannot be recorded. */
    private function audit(GameCharacter $character, string $kind, string $action, ?string $imageId,
        ?int $userId, ?int $adminId): void
    {
        $this->database->connection('app')->table('character_image_audit')->insert([
            'character_id' => $character->id, 'image_id' => $imageId, 'kind' => $kind, 'action' => $action,
            'user_id' => $userId, 'admin_id' => $adminId, 'created_at' => now(),
        ]);
    }
}
