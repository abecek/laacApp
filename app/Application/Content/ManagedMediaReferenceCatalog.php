<?php

declare(strict_types=1);

namespace App\Application\Content;

final readonly class ManagedMediaReferenceCatalog
{
    /** @param iterable<ManagedMediaReferenceSource> $sources */
    public function __construct(
        private iterable $sources,
        private ContentMediaConfiguration $configuration,
    ) {}

    /** Aggregate protected paths across content domains and future media-library ownership sources. */
    public function protectedPaths(): array
    {
        $paths = [];

        foreach ($this->sources as $source) {
            foreach ($source->protectedPaths() as $path) {
                if ($this->configuration->managesPath($path)) {
                    $paths[$path] = true;
                }
            }
        }

        return $paths;
    }
}
