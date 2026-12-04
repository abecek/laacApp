<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameGuild;

use App\Application\GameGuild\Avatars\GuildAvatarResponses;
use Symfony\Component\HttpFoundation\Response;

final class PublicGuildAvatarController
{
    /** Serve only currently attached, source-compatible local pixels; retired references return 404 immediately. */
    public function __invoke(string $image, GuildAvatarResponses $responses): Response
    {
        return $responses->publicImage($image);
    }
}
