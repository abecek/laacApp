<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentMediaReferenceExtractor;
use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Models\Consent\AgreementVersionTranslation;
use App\Models\Content\MediaAsset;

final readonly class AgreementMediaUsageSource implements MediaAssetUsageSource
{
    public function __construct(
        private ContentMediaReferenceExtractor $extractor,
    ) {}

    public function usages(MediaAsset $asset): iterable
    {
        $needles = [$asset->uuid, $asset->path];
        $translations = AgreementVersionTranslation::query()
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
                source: 'agreement_version',
                sourceId: $translation->agreement_version_id,
                label: sprintf(
                    'Agreement version #%d (%s)',
                    $translation->agreement_version_id,
                    $translation->locale,
                ),
            );
        }
    }
}
