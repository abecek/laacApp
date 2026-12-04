<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\GameDriver\CharacterProfileImage;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Exception-only imports document boundary failures without adding runtime collaborators.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class CharacterImageResponses
{
    public function __construct(
        private Factory $files,
        private ReadCharacterImages $images,
        private CharacterImageAccess $access,
        private PublicCharacterEligibility $publicCharacters,
        private AdminPermissionChecker $permissions,
        private CharacterImageConfiguration $configuration,
    ) {}

    /**
     * Serve only a currently public, attached, owner-matched image; unavailable records use a uniform 404.
     *
     * @throws HttpException If the feature, association, visibility or stored file is unavailable.
     * @throws QueryException If current public eligibility or ownership cannot be read.
     * @throws FilesystemException If private storage cannot read the image.
     */
    public function publicImage(CharacterProfileImage $image): Response
    {
        abort_unless($this->configuration->enabled(), 404);
        $character = GameCharacter::query()->find($image->game_character_id);
        abort_unless($character !== null && $this->publicCharacters->queryForServer($character->server_key)
            ->whereKey($character->id)->exists(), 404);
        abort_unless($this->images->forCharacter($character)->get($image->kind)?->id === $image->id, 404);

        return $this->file($image);
    }

    /**
     * Owner previews never make a hidden character's assets publicly accessible.
     *
     * @throws AuthorizationException If the user cannot currently manage this character.
     * @throws HttpException If the reference or stored file is unavailable.
     * @throws QueryException If current ownership metadata cannot be read.
     * @throws FilesystemException If private storage cannot read the image.
     */
    public function ownerImage(CharacterProfileImage $image, User $user): Response
    {
        abort_if($image->game_character_id === null, 404);
        [$character] = $this->access->resolve($user, $image->game_character_id);
        abort_unless($this->images->forCharacter($character)->get($image->kind)?->id === $image->id, 404);

        return $this->file($image);
    }

    /**
     * Admins can inspect currently attached images even when ownership/visibility is restricted.
     *
     * @throws HttpException If the admin lacks access or the reference/file is unavailable.
     * @throws QueryException If current admin permissions cannot be read.
     * @throws FilesystemException If private storage cannot read the image.
     */
    public function adminImage(CharacterProfileImage $image): Response
    {
        abort_unless($this->permissions->currentCan(AdminPermissionKey::PublicUsersView), 403);
        abort_if($image->game_character_id === null, 404);

        return $this->file($image);
    }

    /**
     * Return private, non-cacheable raster bytes; never trust arbitrary database paths or uploaded file names.
     *
     * @throws HttpException If stored path, MIME or file size is inconsistent.
     */
    private function file(CharacterProfileImage $image): Response
    {
        abort_unless(preg_match('~^character-images/[0-9A-HJKMNP-TV-Z]{26}\.(png|jpg|webp)$~D', $image->path), 404);
        abort_unless(in_array($image->mime_type, ['image/png', 'image/jpeg', 'image/webp'], true), 404);
        $disk = $this->files->disk($image->disk);
        abort_unless($disk->exists($image->path) && $disk->size($image->path) === $image->size_bytes
            && $image->size_bytes <= 10_485_760, 404);

        return response($disk->get($image->path), 200, [
            'Content-Type' => $image->mime_type, 'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Cross-Origin-Resource-Policy' => 'same-origin', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
