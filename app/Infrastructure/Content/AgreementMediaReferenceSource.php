<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentMediaReferenceExtractor;
use App\Application\Content\ManagedMediaReferenceSource;
use App\Models\Consent\AgreementVersionTranslation;

final readonly class AgreementMediaReferenceSource implements ManagedMediaReferenceSource
{
    public function __construct(
        private ContentMediaReferenceExtractor $extractor,
    ) {}

    public function protectedPaths(): iterable
    {
        $paths = [];

        AgreementVersionTranslation::query()
            ->whereNotNull('body')
            ->select(['id', 'body'])
            ->orderBy('id')
            ->chunkById(200, function ($translations) use (&$paths): void {
                foreach ($translations as $translation) {
                    foreach ($this->extractor->fromHtml($translation->body) as $path) {
                        $paths[$path] = true;
                    }
                }
            });

        return array_keys($paths);
    }
}
