<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameCharacter;

use App\Application\GameCharacter\Images\CharacterImageResponses;
use App\Models\GameDriver\CharacterProfileImage;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class PublicCharacterImageController
{
    /**
     * Delegate current public-visibility checks on every asset request.
     *
     * @throws HttpException If the character, association or stored file is not publicly available.
     * @throws QueryException If current eligibility cannot be read.
     * @throws FilesystemException If private storage is unavailable.
     */
    public function __invoke(CharacterProfileImage $image, CharacterImageResponses $responses): Response
    {
        return $responses->publicImage($image);
    }
}
