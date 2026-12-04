<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\GameCharacter\Images\CharacterImageResponses;
use App\Models\GameDriver\CharacterProfileImage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class PublicAccountCharacterImageController
{
    /**
     * Delegate authenticated previews without exposing storage URLs.
     *
     * @throws AuthorizationException If ownership/lifecycle access is denied.
     * @throws HttpException If the session, reference or file is unavailable.
     * @throws QueryException If ownership cannot be read.
     * @throws FilesystemException If private storage is unavailable.
     */
    public function __invoke(
        CharacterProfileImage $image,
        Request $request,
        CharacterImageResponses $responses,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $responses->ownerImage($image, $user);
    }
}
