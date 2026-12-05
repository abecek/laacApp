<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterData;
use DateTimeImmutable;
use Laac\TfsGameDriver\Contracts\TfsAccountVisibilityProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;

final readonly class TfsCharacterRowMapper
{
    public function __construct(
        private TfsCharacterSchemaProfileInterface $schema,
        private TfsPublicVocationPolicyInterface $vocations,
        private ?TfsVocationCatalog $promotionCatalog = null,
    ) {}

    /** Map the same allowlisted source fields for both bulk and online observations. */
    public function map(object $row, ?array $skills = null): GameCharacterData
    {
        $sourceKey = (string) ($row->vocation ?? '');
        if ($this->promotionCatalog !== null) {
            $sourceKey = (string) $this->promotionCatalog->promotedKey((int) $sourceKey, (int) $row->promotion);
        }
        $vocation = $this->vocations->presentationFor($sourceKey);

        return new GameCharacterData(
            externalCharacterId: (string) ($row->id ?? ''),
            externalAccountId: (string) ($row->account_id ?? ''),
            name: (string) ($row->name ?? ''),
            level: (int) ($row->level ?? -1),
            experience: (string) ($row->experience ?? ''),
            vocationKey: $sourceKey,
            sexKey: $this->schema->sexKey((int) ($row->sex ?? -1)),
            visible: $this->schema->isVisible($row),
            privileged: $this->schema->isPrivileged((int) ($row->group_id ?? 0)),
            lastLoginAt: $this->timestamp((int) ($row->lastlogin ?? 0)),
            lastLogoutAt: $this->timestamp((int) ($row->lastlogout ?? 0)),
            vocationName: $vocation->name,
            vocationGroupKey: $vocation->groupKey,
            vocationGroupName: $vocation->groupName,
            skills: $skills,
            defaultPublicVisible: ! ($this->schema instanceof TfsAccountVisibilityProfileInterface)
                || $this->schema->publicAccountType((int) ($row->account_type ?? 1)),
        );
    }

    private function timestamp(int $timestamp): ?DateTimeImmutable
    {
        return $timestamp > 0 ? new DateTimeImmutable('@'.$timestamp) : null;
    }
}
