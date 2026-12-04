<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\GameGuild\Avatars\GuildAvatarResponses;
use Symfony\Component\HttpFoundation\Response;

final class AdminGuildAvatarController
{
    /** Keep all ACL and private-storage handling in the shared response application boundary. */
    public function __invoke(string $image, GuildAvatarResponses $responses): Response
    {
        return $responses->adminImage($image);
    }
}
