<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use Illuminate\Database\QueryException;

interface GameGuildAuthorityInterface
{
    /**
     * @param  list<string>  $accountIds  Current verified portal links, scoped to this resolved source.
     *
     * @throws QueryException If current engine leadership/membership cannot be verified.
     */
    public function guildRole(string $guildId, array $accountIds, int $createdAt): string;

    /**
     * Return current authority per owned member, never an account's highest role applied to all its characters.
     *
     * @param  list<string>  $accountIds
     * @return array<array-key, string>
     *
     * @throws QueryException If current source ownership/membership cannot be verified.
     */
    public function guildCharacterRoles(string $guildId, array $accountIds, int $createdAt): array;
}
