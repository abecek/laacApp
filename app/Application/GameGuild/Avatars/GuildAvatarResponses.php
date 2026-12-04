<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Avatars;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildImageFile;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class GuildAvatarResponses
{
    public function __construct(
        private GuildQueries $guilds,
        private GuildConfiguration $configuration,
        private AdminPermissionChecker $permissions,
        private Factory $files,
    ) {}

    /**
     * @throws HttpException If feature visibility or current public source identity disallows this image.
     * @throws QueryException If the attached image cannot be resolved.
     * @throws FilesystemException If private storage cannot inspect or read the file.
     */
    public function publicImage(string $id): Response
    {
        abort_unless($this->configuration->enabled(), 404);
        $image = GuildImageFile::query()->findOrFail($id);
        abort_unless($image->guild_id !== null && $this->guilds->guilds()->whereKey($image->guild_id)->exists(), 404);

        return $this->file($image);
    }

    /**
     * Moderation preview remains available when public modules are switched off.
     *
     * @throws HttpException If admin permission or an attached guild reference is missing.
     * @throws QueryException If image metadata cannot be read.
     * @throws FilesystemException If private storage cannot read the sanitized raster.
     */
    public function adminImage(string $id): Response
    {
        abort_unless($this->permissions->currentCan(AdminPermissionKey::GameGuildsView), 403);
        $image = GuildImageFile::query()->findOrFail($id);
        abort_unless($image->guild_id !== null && GameGuild::query()->whereKey($image->guild_id)
            ->where($this->configuration->scope())->exists(), 404);

        return $this->file($image);
    }

    /**
     * @throws HttpException If path/bytes metadata are inconsistent or the reference was retired.
     * @throws FilesystemException If private storage cannot read the sanitized raster.
     */
    private function file(GuildImageFile $image): Response
    {
        abort_unless(preg_match('~^guild-images/[0-9A-HJKMNP-TV-Z]{26}\.png$~D', $image->path), 404);
        $disk = $this->files->disk('local');
        abort_unless($image->size_bytes <= 2097152 && $disk->exists($image->path)
            && $disk->size($image->path) === $image->size_bytes, 404);

        return response($disk->get($image->path), 200, ['Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Cross-Origin-Resource-Policy' => 'same-origin']);
    }
}
