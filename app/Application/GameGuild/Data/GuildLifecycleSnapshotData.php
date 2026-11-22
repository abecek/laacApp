<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GuildLifecycleSnapshotData
{
    /**
     * @param  list<array{
     *     id: string, name: string, account: string, rank: string, role: int, level: int, eligible: bool
     * }>  $members
     * @param  array{started: string, moderator: string, reason_hash: string}|null  $permanentBan
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Snapshot values describe source facts.
     */
    public function __construct(
        public string $owner,
        public array $members,
        public ?array $permanentBan,
        public bool $activeWar,
        public bool $ownsGuildHouse = false,
    ) {}

    /**
     * Find a source member without depending on local character import or portal account ownership.
     *
     * @return array{
     *     id: string, name: string, account: string, rank: string, role: int, level: int, eligible: bool
     * }|null
     */
    public function member(string $id): ?array
    {
        return array_find($this->members, fn ($member) => $member['id'] === $id);
    }
}
