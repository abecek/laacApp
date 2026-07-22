@php
    use App\Models\Content\MediaAlbum;

    /** @var MediaAlbum $record */
@endphp

@livewire(
    \App\Livewire\Admin\Content\MediaAlbumAssetManager::class,
    ['albumId' => (int) $record->getKey()],
    key('media-album-assets-'.$record->getKey()),
)
