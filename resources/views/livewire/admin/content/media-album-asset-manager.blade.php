@php
    use App\Models\Content\MediaAlbum;
    use App\Application\Content\Data\MediaAlbumAssetTileData;
    use Illuminate\Contracts\Pagination\LengthAwarePaginator;

    /** @var MediaAlbum $album */
    /** @var LengthAwarePaginator<int, MediaAlbumAssetTileData> $attachedAssets */
    /** @var LengthAwarePaginator<int, MediaAlbumAssetTileData> $availableAssets */
    /** @var bool $canUpdate */
@endphp

<div class="space-y-6">
    @if ($statusMessage !== null)
        <div class="rounded-xl bg-success-50 px-4 py-3 text-sm font-medium text-success-700 ring-1 ring-success-600/20 dark:bg-success-500/10 dark:text-success-400 dark:ring-success-500/20">
            {{ $statusMessage }}
        </div>
    @endif

    <x-filament::section
        heading="Attached images ({{ $attachedAssets->total() }})"
        description="Images currently organized in this album. Removing one here does not delete its Media Library asset."
    >
        @if ($canUpdate)
            <x-slot name="afterHeader">
                <x-filament::button
                    type="button"
                    size="sm"
                    x-on:click="$dispatch('open-modal', { id: 'add-images-to-media-album-{{ $album->getKey() }}' })"
                >
                    Add images
                </x-filament::button>
            </x-slot>
        @endif

        @if ($attachedAssets->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">No images are attached to this album yet.</p>
        @else
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6">
                @foreach ($attachedAssets as $asset)
                    <article
                        wire:key="attached-media-asset-{{ $asset->id }}"
                        class="overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10"
                    >
                        <div class="flex h-36 items-center justify-center border-b border-gray-200 p-2 dark:border-white/10">
                            @if ($asset->url !== null)
                                <img
                                    src="{{ $asset->url }}"
                                    alt="{{ $asset->label }}"
                                    class="max-h-full max-w-full object-contain"
                                    loading="lazy"
                                >
                            @else
                                <span class="text-xs text-gray-500 dark:text-gray-400">Preview unavailable</span>
                            @endif
                        </div>

                        <div class="space-y-3 p-3">
                            <div>
                                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" title="{{ $asset->label }}">
                                    {{ $asset->label }}
                                </p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    #{{ $asset->id }} · {{ $asset->width }}×{{ $asset->height }}
                                </p>
                            </div>

                            @if ($canUpdate)
                                <x-filament::button
                                    type="button"
                                    size="xs"
                                    color="danger"
                                    outlined
                                    wire:click="removeAsset({{ $asset->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="removeAsset({{ $asset->id }})"
                                >
                                    Remove
                                </x-filament::button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($attachedAssets->hasPages())
                <div class="mt-4">{{ $attachedAssets->onEachSide(1)->links() }}</div>
            @endif
        @endif
    </x-filament::section>

    @if ($canUpdate)
        <x-filament::modal
            id="add-images-to-media-album-{{ $album->getKey() }}"
            width="7xl"
            heading="Add images"
            description="Search active Media Library assets by display name, ID, or UUID, then add them with one click."
            sticky-header
        >
            <div class="mb-5 max-w-xl">
                <x-filament::input.wrapper>
                    <x-filament::input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search Media Library…"
                    />
                </x-filament::input.wrapper>
            </div>

            @if ($availableAssets->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trim($search) === '' ? 'Every active asset is already attached.' : 'No matching unattached assets were found.' }}
                </p>
            @else
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6">
                    @foreach ($availableAssets as $asset)
                        <article
                            wire:key="available-media-asset-{{ $asset->id }}"
                            class="overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10"
                        >
                            <div class="flex h-28 items-center justify-center border-b border-gray-200 p-2 dark:border-white/10">
                                @if ($asset->url !== null)
                                    <img
                                        src="{{ $asset->url }}"
                                        alt="{{ $asset->label }}"
                                        class="max-h-full max-w-full object-contain"
                                        loading="lazy"
                                    >
                                @else
                                    <span class="text-xs text-gray-500 dark:text-gray-400">Preview unavailable</span>
                                @endif
                            </div>

                            <div class="space-y-3 p-3">
                                <div>
                                    <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" title="{{ $asset->label }}">
                                        {{ $asset->label }}
                                    </p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        #{{ $asset->id }} · {{ $asset->mimeType }}
                                    </p>
                                </div>

                                <x-filament::button
                                    type="button"
                                    size="xs"
                                    wire:click="addAsset({{ $asset->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="addAsset({{ $asset->id }})"
                                >
                                    Add
                                </x-filament::button>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($availableAssets->hasPages())
                    <div class="mt-4">{{ $availableAssets->onEachSide(1)->links() }}</div>
                @endif
            @endif
        </x-filament::modal>
    @endif
</div>
