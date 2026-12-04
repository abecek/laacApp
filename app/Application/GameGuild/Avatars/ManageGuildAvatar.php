<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Avatars;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActionLimiter;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\Media\Data\ImageUploadPolicy;
use App\Application\Media\RasterImageCodec;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildImageFile;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ManageGuildAvatar
{
    public function __construct(
        private VerifyGuildOfficer $officers,
        private GuildConfiguration $configuration,
        private RasterImageCodec $codec,
        private DatabaseManager $database,
        private Factory $files,
        private AdminPermissionChecker $permissions,
        private GuildActionLimiter $limiter,
    ) {}

    /** @throws InvalidArgumentException If configured image dimensions or byte limits are invalid. */
    public function policy(): ImageUploadPolicy
    {
        $size = $this->configuration->number('avatar_size', 1, 512);

        return new ImageUploadPolicy($this->configuration->number('avatar_max_bytes', 1_024, 2_097_152),
            $size, $size, $size * $size, minWidth: $size, minHeight: $size);
    }

    /**
     * Null means removal; both paths require a fresh leader check and record an atomic portal audit.
     *
     * @throws AuthorizationException If current source leadership or admin permission does not authorize the edit.
     * @throws GameDriverOperationException If the source driver cannot initialize for a leader-authorized edit.
     * @throws ValidationException If uploaded image pixels fail validation.
     * @throws RuntimeException If private storage cannot confirm the sanitized write.
     * @throws QueryException If publication/audit cannot be committed.
     * @throws InvalidArgumentException If operator upload limits or source configuration are invalid.
     * @throws FilesystemException If the private disk throws on the staged image write.
     * @throws ModelNotFoundException If the guild or staged image disappears before publication.
     * @throws PDOException If the publication transaction cannot begin, commit or roll back.
     * @throws Throwable If a publication transaction lifecycle listener propagates another failure.
     */
    public function change(User|AdminUser $actor, GameGuild $guild, ?UploadedFile $file): void
    {
        if ($actor instanceof User) {
            $this->limiter->management($actor);
        }
        $this->authorize($actor, $guild);
        $staged = $file === null ? null : $this->stage($file);
        $this->database->connection('app')->transaction(function () use ($actor, $guild, $staged): void {
            $current = GameGuild::query()->whereKey($guild->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $current);
            $previousImage = GuildImageFile::query()->where('guild_id', $current->id)->value('id');
            GuildImageFile::query()->where('guild_id', $current->id)
                ->update(['guild_id' => null, 'updated_at' => now()]);
            if ($staged !== null) {
                $image = GuildImageFile::query()->whereKey($staged->id)->lockForUpdate()->firstOrFail();
                $image->update(['guild_id' => $current->id]);
            }
            $current->update(['avatar_path' => $staged?->path]);
            GuildOperation::query()->create([...$this->configuration->scope(),
                'operation_key' => (string) Str::ulid(), 'guild_id' => $current->id,
                'user_id' => $actor instanceof User ? $actor->id : null,
                'admin_id' => $actor instanceof AdminUser ? $actor->id : null,
                'action' => $staged === null ? 'avatar_remove' : 'avatar_update', 'state' => 'confirmed',
                'payload' => ['image_id' => $staged?->id, 'before' => ['image_id' => $previousImage],
                    'after' => ['image_id' => $staged?->id, 'size_bytes' => $staged?->size_bytes]]]);
        });
    }

    /**
     * @throws AuthorizationException If current source/portal state cannot authorize a presentation mutation.
     * @throws QueryException If fresh leadership cannot be read from the configured source.
     * @throws GameDriverOperationException If the source driver cannot initialize for a leader-authorized edit.
     */
    private function authorize(User|AdminUser $actor, GameGuild $guild): void
    {
        if ($guild->name_hold_operation_id !== null || $guild->source_missing_at !== null || $guild->deleted_at !== null
            || $guild->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()) {
            throw new AuthorizationException;
        }
        if ($actor instanceof AdminUser) {
            if (! $this->permissions->can($actor, AdminPermissionKey::GameGuildsView)
                || ! $this->permissions->can($actor, AdminPermissionKey::GameGuildsManage)) {
                throw new AuthorizationException;
            }

            return;
        }
        if ($this->officers->role($actor, $guild) !== 'leader') {
            throw new AuthorizationException;
        }
    }

    /**
     * Persist staged metadata before storage, leaving recoverable private orphans on any publication failure.
     *
     * @throws ValidationException If image validation or sanitized byte size exceeds the configured policy.
     * @throws RuntimeException If private storage cannot confirm the encoded image.
     * @throws QueryException If staged metadata cannot be persisted.
     * @throws InvalidArgumentException If operator upload limits are malformed.
     * @throws FilesystemException If the private disk throws on write.
     */
    private function stage(UploadedFile $file): GuildImageFile
    {
        $policy = $this->policy();
        [$pixels] = $this->codec->decode($file, $policy);
        try {
            $contents = $this->codec->encode($pixels, 'image/png');
        } finally {
            imagedestroy($pixels);
        }
        if (strlen($contents) > $policy->maxBytes) {
            throw ValidationException::withMessages(['upload' => __('The image exceeds the allowed file size.')]);
        }
        $id = (string) Str::ulid();
        $image = GuildImageFile::query()->create(['id' => $id, 'path' => 'guild-images/'.$id.'.png',
            'size_bytes' => strlen($contents)]);
        if (! $this->files->disk('local')->put($image->path, $contents)) {
            throw new RuntimeException('The sanitized guild avatar could not be stored.');
        }

        return $image;
    }
}
