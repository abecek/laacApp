<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentMediaReferenceExtractor;
use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Models\Content\ContentEntryTranslation;
use App\Models\Content\MediaAsset;

final readonly class ContentEntryMediaUsageSource implements MediaAssetUsageSource
{
    public function __construct(
        private ContentMediaReferenceExtractor $extractor,
    ) {}

    public function usages(MediaAsset $asset): iterable
    {
        $needles = [$asset->uuid, $asset->path];
        $translations = ContentEntryTranslation::query()
            ->with('entry')
            ->where(function ($query) use ($needles): void {
                foreach ($needles as $needle) {
                    $query->orWhere('body', 'like', '%'.$needle.'%');
                }
            })
            ->get();

        foreach ($translations as $translation) {
            if (array_intersect($needles, $this->extractor->fromHtml($translation->body)) === []) {
                continue;
            }

            yield new MediaAssetUsageData(
                source: 'content_entry',
                sourceId: $translation->content_entry_id,
                label: sprintf(
                    '%s #%d (%s)',
                    $translation->entry->type->value,
                    $translation->content_entry_id,
                    $translation->locale,
                ),
            );
        }
    }
}
