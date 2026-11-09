<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

interface TfsGuildAuthorityInterface
{
    /**
     * @param  list<string>  $accountIds  Verified portal account identities.
     *
     * @throws QueryException If current engine guild authority cannot be read.
     */
    public function role(Connection $connection, string $guildId, array $accountIds, int $createdAt): string;

    /**
     * @param  list<string>  $accountIds
     * @return array<array-key, string>
     *
     * @throws QueryException If the current source member roles cannot be read.
     */
    public function characterRoles(Connection $connection, string $guildId, array $accountIds, int $createdAt): array;
}
