<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets\Support;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\MediaAssetUsageCatalog;
use App\Domain\Content\ContentType;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Filament\Resources\CmsPages\CmsPageResource;
use App\Filament\Resources\ContentEntries\ContentEntryResource;
use App\Filament\Resources\MediaAlbums\MediaAlbumResource;
use App\Models\Consent\AgreementVersion;
use App\Models\Content\ContentEntry;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use App\Models\Content\MediaAssetVariant;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class MediaAssetDetailsViewData
{
    public function __construct(
        private MediaAssetUrlGenerator $urls,
        private MediaAssetUsageCatalog $usageCatalog,
    ) {}

    /**
     * @return array{
     *     representations:list<array{key:string,label:string,url:?string,mime_type:string,size_bytes:int,width:int,height:int,disk:string,path:string,checksum_sha256:string}>,
     *     usages:list<array{label:string,source:string,url:?string}>
     * }
     */
    public function for(MediaAsset $asset): array
    {
        $asset->loadMissing(['uploader', 'variants']);

        return [
            'representations' => [
                $this->original($asset),
                ...$asset->variants
                    ->sortBy('key')
                    ->map(fn (MediaAssetVariant $variant): array => $this->variant($asset, $variant))
                    ->values()
                    ->all(),
            ],
            'usages' => array_map($this->usage(...), $this->usageCatalog->usages($asset)),
        ];
    }

    /** @return array{key:string,label:string,url:?string,mime_type:string,size_bytes:int,width:int,height:int,disk:string,path:string,checksum_sha256:string} */
    private function original(MediaAsset $asset): array
    {
        return [
            'key' => 'original',
            'label' => 'Original',
            'url' => $this->urls->forAsset($asset),
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'disk' => $asset->disk,
            'path' => $asset->path,
            'checksum_sha256' => $asset->checksum_sha256,
        ];
    }

    /** @return array{key:string,label:string,url:?string,mime_type:string,size_bytes:int,width:int,height:int,disk:string,path:string,checksum_sha256:string} */
    private function variant(MediaAsset $asset, MediaAssetVariant $variant): array
    {
        return [
            'key' => $variant->key,
            'label' => str($variant->key)->headline()->toString(),
            'url' => $this->urls->forAsset($asset, $variant->key),
            'mime_type' => $variant->mime_type,
            'size_bytes' => $variant->size_bytes,
            'width' => $variant->width,
            'height' => $variant->height,
            'disk' => $variant->disk,
            'path' => $variant->path,
            'checksum_sha256' => $variant->checksum_sha256,
        ];
    }

    /** @return array{label:string,source:string,url:?string} */
    private function usage(MediaAssetUsageData $usage): array
    {
        return match ($usage->source) {
            'content_entry' => $this->contentEntryUsage($usage),
            'agreement_version' => $this->agreementUsage($usage),
            'gallery' => $this->galleryUsage($usage),
            default => [
                'label' => $usage->label,
                'source' => str($usage->source)->headline()->toString(),
                'url' => null,
            ],
        };
    }

    /** @return array{label:string,source:string,url:?string} */
    private function contentEntryUsage(MediaAssetUsageData $usage): array
    {
        $entry = ContentEntry::query()->withTrashed()->find($usage->sourceId);

        if (! $entry instanceof ContentEntry) {
            return ['label' => $usage->label, 'source' => 'Content entry', 'url' => null];
        }

        $resource = $entry->type === ContentType::Page
            ? CmsPageResource::class
            : ContentEntryResource::class;

        return [
            'label' => $usage->label,
            'source' => match ($entry->type) {
                ContentType::News => 'News',
                ContentType::Changelog => 'Changelog',
                ContentType::Page => 'CMS Page',
            },
            'url' => $resource::canEdit($entry)
                ? $resource::getUrl('edit', ['record' => $entry])
                : null,
        ];
    }

    /** @return array{label:string,source:string,url:?string} */
    private function agreementUsage(MediaAssetUsageData $usage): array
    {
        $version = AgreementVersion::query()->find($usage->sourceId);

        return [
            'label' => $usage->label,
            'source' => 'Agreement',
            'url' => $version instanceof AgreementVersion && AgreementResource::canEdit($version)
                ? AgreementResource::getUrl('edit', ['record' => $version])
                : null,
        ];
    }

    /** @return array{label:string,source:string,url:?string} */
    private function galleryUsage(MediaAssetUsageData $usage): array
    {
        $album = MediaAlbum::query()->find($usage->sourceId);

        return [
            'label' => $usage->label,
            'source' => 'Gallery',
            'url' => $album instanceof MediaAlbum && MediaAlbumResource::canView($album)
                && MediaAlbumResource::canEdit($album) ? MediaAlbumResource::getUrl('edit', ['record' => $album]) : null,
        ];
    }
}
