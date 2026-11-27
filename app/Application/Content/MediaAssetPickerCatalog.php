<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use App\Models\Content\MediaAssetVariant;
use Illuminate\Database\Eloquent\Builder;

/** Read-only, paginated catalog used by visual Media Library pickers. */
final readonly class MediaAssetPickerCatalog
{
    private const int PER_PAGE = 48;

    public function __construct(private MediaAssetUrlGenerator $urls) {}

    /**
     * @return array{
     *     items:array<int, array{id:int,uuid:string,label:string,thumbnail_url:?string,mime_type:string,width:int,height:int}>,
     *     page:int,last_page:int,total:int,from:int|null,to:int|null
     * }
     */
    public function search(string $search = '', string $album = 'all', int $page = 1): array
    {
        $search = trim($search);
        $page = max(1, $page);

        $query = MediaAsset::query()
            ->with('variants')
            ->where('gallery_only', false)
            ->whereNull('purged_at')
            ->when($album === 'unfiled', fn (Builder $query): Builder => $query->whereDoesntHave('albums'))
            ->when(ctype_digit($album), fn (Builder $query): Builder => $query->whereHas(
                'albums',
                fn (Builder $query): Builder => $query->whereKey((int) $album),
            ))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('display_name', 'like', '%'.$search.'%')
                        ->orWhere('uuid', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search);
                    }
                });
            })
            ->latest('id')
            ->paginate(self::PER_PAGE, page: $page);

        return [
            'items' => $query->getCollection()
                ->map(fn (MediaAsset $asset): array => $this->asset($asset))
                ->values()
                ->all(),
            'page' => $query->currentPage(),
            'last_page' => $query->lastPage(),
            'total' => $query->total(),
            'from' => $query->firstItem(),
            'to' => $query->lastItem(),
        ];
    }

    /** @return array{id:int,uuid:string,label:string,thumbnail_url:?string,mime_type:string,width:int,height:int}|null */
    public function find(string $uuid): ?array
    {
        $asset = MediaAsset::query()
            ->with('variants')
            ->where('gallery_only', false)
            ->whereNull('purged_at')
            ->where('uuid', $uuid)
            ->first();

        return $asset instanceof MediaAsset ? $this->asset($asset) : null;
    }

    /** @return array<string, string> */
    public function albums(): array
    {
        return MediaAlbum::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(
            fn (string $name, int|string $id): array => [(string) $id => $name],
        )->all();
    }

    /** @return array{id:int,uuid:string,label:string,thumbnail_url:?string,mime_type:string,width:int,height:int} */
    private function asset(MediaAsset $asset): array
    {
        $hasThumbnail = $asset->variants->contains(
            fn (MediaAssetVariant $variant): bool => $variant->key === 'thumbnail',
        );

        return [
            'id' => (int) $asset->getKey(),
            'uuid' => $asset->uuid,
            'label' => $asset->display_name ?: 'Image #'.$asset->getKey(),
            'thumbnail_url' => $hasThumbnail ? $this->urls->forAsset($asset, 'thumbnail') : null,
            'mime_type' => $asset->mime_type,
            'width' => $asset->width,
            'height' => $asset->height,
        ];
    }
}
