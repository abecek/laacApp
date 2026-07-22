<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\Data\MediaAlbumAssetTileData;
use App\Application\Content\MediaAlbumEditor;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class MediaAlbumAssetManager extends Component
{
    use WithPagination;

    public int $albumId;

    public string $search = '';

    public ?string $statusMessage = null;

    public function mount(int $albumId): void
    {
        $this->albumId = $albumId;
        $this->album();
        $this->assertCanView();
    }

    public function updatedSearch(): void
    {
        $this->resetPage('availableAssetsPage');
    }

    public function addAsset(int $assetId, MediaAlbumEditor $editor): void
    {
        $actor = $this->actor(AdminPermissionKey::ContentMediaUpdate);
        $asset = MediaAsset::query()->whereNull('purged_at')->findOrFail($assetId);
        $changed = $editor->addAssets($actor, $this->album(), [(int) $asset->getKey()]);
        $this->statusMessage = $changed === 1
            ? 'Image added to the album.'
            : 'The image already belongs to this album.';
        $this->resetPage('availableAssetsPage');
    }

    public function removeAsset(int $assetId, MediaAlbumEditor $editor): void
    {
        $actor = $this->actor(AdminPermissionKey::ContentMediaUpdate);
        $changed = $editor->removeAssets($actor, $this->album(), [$assetId]);
        $this->statusMessage = $changed === 1
            ? 'Image removed from the album. The Media Library asset was not deleted.'
            : 'The image is no longer assigned to this album.';
        $this->resetPage('albumAssetsPage');
    }

    public function render(
        AdminPermissionChecker $permissions,
        MediaAssetUrlGenerator $urls,
    ): View {
        $this->assertCanView();
        $album = $this->album();

        return view('livewire.admin.content.media-album-asset-manager', [
            'album' => $album,
            'attachedAssets' => $this->attachedAssets($album, $urls),
            'availableAssets' => $this->availableAssets($album, $urls),
            'canUpdate' => $permissions->currentCan(AdminPermissionKey::ContentMediaUpdate),
        ]);
    }

    /** @return LengthAwarePaginator<int, MediaAlbumAssetTileData> */
    private function attachedAssets(MediaAlbum $album, MediaAssetUrlGenerator $urls): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, MediaAsset> $assets */
        $assets = $album->assets()
            ->with('variants')
            ->latest('media_assets.id')
            ->paginate(24, pageName: 'albumAssetsPage');

        return $this->tilePaginator($assets, $urls, 'albumAssetsPage');
    }

    /** @return LengthAwarePaginator<int, MediaAlbumAssetTileData> */
    private function availableAssets(MediaAlbum $album, MediaAssetUrlGenerator $urls): LengthAwarePaginator
    {
        $search = trim($this->search);

        /** @var LengthAwarePaginator<int, MediaAsset> $assets */
        $assets = MediaAsset::query()
            ->with('variants')
            ->whereNull('purged_at')
            ->whereDoesntHave('albums', fn (Builder $query): Builder => $query->whereKey($album->getKey()))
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
            ->paginate(12, pageName: 'availableAssetsPage');

        return $this->tilePaginator($assets, $urls, 'availableAssetsPage');
    }

    /**
     * @param  LengthAwarePaginator<int, MediaAsset>  $assets
     * @return LengthAwarePaginator<int, MediaAlbumAssetTileData>
     */
    private function tilePaginator(
        LengthAwarePaginator $assets,
        MediaAssetUrlGenerator $urls,
        string $pageName,
    ): LengthAwarePaginator {
        $tiles = $assets->getCollection()->map(
            fn (MediaAsset $asset): MediaAlbumAssetTileData => $this->assetData($asset, $urls),
        );

        return new LengthAwarePaginator(
            $tiles,
            $assets->total(),
            $assets->perPage(),
            $assets->currentPage(),
            [
                'path' => request()->url(),
                'query' => request()->query(),
                'pageName' => $pageName,
            ],
        );
    }

    private function assetData(MediaAsset $asset, MediaAssetUrlGenerator $urls): MediaAlbumAssetTileData
    {
        return new MediaAlbumAssetTileData(
            id: (int) $asset->getKey(),
            label: $asset->display_name ?: 'Image #'.$asset->getKey(),
            url: $urls->forAsset($asset, 'thumbnail'),
            mimeType: $asset->mime_type,
            width: $asset->width,
            height: $asset->height,
        );
    }

    private function album(): MediaAlbum
    {
        return MediaAlbum::query()->findOrFail($this->albumId);
    }

    private function assertCanView(): void
    {
        $this->actor(AdminPermissionKey::ContentMediaView);
    }

    private function actor(AdminPermissionKey $permission): AdminUser
    {
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_unless(
            $actor instanceof AdminUser && app(AdminPermissionChecker::class)->can($actor, $permission),
            403,
        );

        return $actor;
    }
}
