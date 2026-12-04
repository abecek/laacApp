<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\GameCharacter\Images\CharacterImageResponses;
use App\Models\GameDriver\CharacterProfileImage;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AdminCharacterImageController
{
    /**
     * Delegate permission-checked moderator previews.
     *
     * @throws HttpException If permission, reference or stored file is unavailable.
     * @throws QueryException If permission metadata cannot be read.
     * @throws FilesystemException If private storage is unavailable.
     */
    public function __invoke(CharacterProfileImage $image, CharacterImageResponses $responses): Response
    {
        return $responses->adminImage($image);
    }
}
