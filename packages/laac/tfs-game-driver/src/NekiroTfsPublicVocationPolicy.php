<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

/** Apply public aliases used by the verified Nekiro deployment without changing engine-owned vocation semantics. */
final readonly class NekiroTfsPublicVocationPolicy
{
    public function __construct(private TfsVocationCatalog $catalog) {}

    /** Resolve the public label and filter group while retaining the source key in the character DTO. */
    public function presentationFor(string $sourceKey): TfsVocationDefinition
    {
        $source = $this->catalog->definitionFor($sourceKey);
        $aliasTargetKey = $this->aliasTargetKey($source->key);

        if ($aliasTargetKey === null) {
            return $source;
        }

        return $this->catalog->definitionFor($aliasTargetKey);
    }

    /**
     * Keep installation-specific technical vocation aliases in one explicit customization point.
     *
     * The active OTS stores temporary Druid forms as independent engine vocations. They remain distinct source facts,
     * but the portal presents and filters them as Druid. Add future technical aliases here by source and target ID.
     */
    private function aliasTargetKey(string $sourceKey): ?string
    {
        return match ($sourceKey) {
            '20', '21', '23' => '12',
            default => null,
        };
    }
}
