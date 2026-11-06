<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Data\GameVocationData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Laac\TfsGameDriver\TfsVocationCatalog;
use Laac\TfsGameDriver\TfsVocationDefinition;

/** Apply optional operator aliases without changing engine-owned vocation semantics. */
final readonly class NekiroTfsPublicVocationPolicy implements TfsPublicVocationPolicyInterface
{
    /** @param array<int|string, mixed> $aliases */
    public function __construct(
        private TfsVocationCatalog $catalog,
        private array $aliases = [],
    ) {}

    /** Resolve the public label and filter group while retaining the source key in the character DTO. */
    public function presentationFor(string $sourceKey): TfsVocationDefinition
    {
        $source = $this->catalog->definitionFor($sourceKey);
        $aliasTargetKey = $this->aliases[$source->key] ?? null;

        if ($aliasTargetKey === null) {
            return $source;
        }

        return $this->catalog->definitionFor((string) $aliasTargetKey);
    }

    /** Reuse the synchronization mapping for every source ID, including aliases and promotions. */
    public function vocationCatalog(): array
    {
        $this->ensureIsValid();

        return array_map(function (string $sourceKey): GameVocationData {
            $public = $this->presentationFor($sourceKey);

            return new GameVocationData($sourceKey, $public->name, $public->groupKey, $public->groupName);
        }, $this->catalog->sourceKeys());
    }

    /** Fail schema inspection when an operator alias is malformed or references an unknown vocation. */
    public function ensureIsValid(): void
    {
        $this->catalog->ensureIsValid();

        foreach ($this->aliases as $sourceKey => $targetKey) {
            $sourceKey = is_int($sourceKey) ? (string) $sourceKey : $sourceKey;

            if (! is_string($sourceKey)
                || (! is_string($targetKey) && ! is_int($targetKey))
                || preg_match('/^(0|[1-9][0-9]{0,9})$/', $sourceKey) !== 1
                || preg_match('/^(0|[1-9][0-9]{0,9})$/', (string) $targetKey) !== 1
            ) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::ConfigurationInvalid,
                    'The TFS public vocation aliases are invalid.',
                );
            }

            $this->catalog->definitionFor($sourceKey);
            $this->catalog->definitionFor((string) $targetKey);
        }
    }
}
