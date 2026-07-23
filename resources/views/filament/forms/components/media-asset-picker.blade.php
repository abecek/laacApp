@php
    use Illuminate\Support\Str;

    $statePath = $getStatePath();
    $modeStatePath = Str::beforeLast($statePath, '.').'.selection_mode';
    $componentKey = $getKey();
    $albumOptions = $getAlbumOptions();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($statePath)),
            mode: $wire.$entangle(@js($modeStatePath)),
            assets: [],
            selected: null,
            search: '',
            album: 'all',
            page: 1,
            lastPage: 1,
            total: 0,
            from: null,
            to: null,
            loading: false,
            failed: false,
            searchTimer: null,
            requestNumber: 0,
            async init() {
                await Promise.all([this.loadAssets(), this.loadSelected()])
            },
            async loadAssets(page = this.page) {
                const requestNumber = ++this.requestNumber
                this.loading = true
                this.failed = false

                try {
                    const result = await $wire.callSchemaComponentMethod(
                        @js($componentKey),
                        'loadAssets',
                        { search: this.search, album: this.album, page },
                    )

                    if (requestNumber !== this.requestNumber) return

                    this.assets = result.items
                    this.page = result.page
                    this.lastPage = result.last_page
                    this.total = result.total
                    this.from = result.from
                    this.to = result.to
                } catch (error) {
                    if (requestNumber === this.requestNumber) this.failed = true
                } finally {
                    if (requestNumber === this.requestNumber) this.loading = false
                }
            },
            async loadSelected() {
                if (! this.state) {
                    this.selected = null
                    return
                }

                this.selected = await $wire.callSchemaComponentMethod(
                    @js($componentKey),
                    'loadSelectedAsset',
                    { uuid: this.state },
                )
            },
            scheduleSearch() {
                clearTimeout(this.searchTimer)
                this.searchTimer = setTimeout(() => this.loadAssets(1), 300)
            },
            select(asset) {
                this.state = asset.uuid
                this.mode = 'library'
                this.selected = asset
            },
            clearSelection() {
                this.state = null
                this.selected = null
            },
            focusTile(index) {
                const tiles = this.$root.querySelectorAll('[data-media-picker-tile]')
                if (! tiles.length) return
                tiles[(index + tiles.length) % tiles.length].focus()
            },
            moveFocus(event, offset) {
                const tiles = [...this.$root.querySelectorAll('[data-media-picker-tile]')]
                const index = tiles.indexOf(event.currentTarget)
                if (index !== -1) this.focusTile(index + offset)
            },
        }"
        x-on:media-picker-refresh.window="loadAssets(1)"
        class="space-y-4"
    >
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem]">
            <label class="block">
                <span class="sr-only">Search Media Library</span>
                <input
                    type="search"
                    x-model="search"
                    x-on:input="scheduleSearch"
                    placeholder="Search by name, ID, or UUID…"
                    autocomplete="off"
                    class="fi-input w-full"
                />
            </label>

            <label class="block">
                <span class="sr-only">Filter by album</span>
                <select x-model="album" x-on:change="loadAssets(1)" class="fi-select-input w-full">
                    <option value="all">All albums</option>
                    <option value="unfiled">Unfiled</option>
                    @foreach ($albumOptions as $albumId => $albumName)
                        <option value="{{ $albumId }}">{{ $albumName }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div
            x-show="selected"
            x-cloak
            class="flex items-center gap-3 rounded-xl border border-primary-300 bg-primary-50 p-3 dark:border-primary-700 dark:bg-primary-950/40"
        >
            <template x-if="selected?.thumbnail_url">
                <img
                    x-bind:src="selected.thumbnail_url"
                    x-bind:alt="selected.label"
                    class="size-12 shrink-0 rounded-lg object-cover ring-1 ring-gray-950/10 dark:ring-white/10"
                />
            </template>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-medium text-primary-700 dark:text-primary-300">Selected image</p>
                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" x-text="selected?.label"></p>
            </div>
            <button
                type="button"
                x-on:click="clearSelection"
                class="fi-btn fi-size-sm fi-color-gray"
                aria-label="Clear selected Media Library image"
            >
                Clear
            </button>
        </div>

        <div class="relative min-h-40" aria-live="polite" x-bind:aria-busy="loading">
            <div
                x-show="loading"
                class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/75 dark:bg-gray-900/75"
            >
                <span class="text-sm font-medium text-gray-600 dark:text-gray-300">Loading images…</span>
            </div>

            <div
                x-show="failed"
                x-cloak
                class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-700 dark:bg-danger-950/40 dark:text-danger-300"
            >
                Media Library images could not be loaded.
                <button type="button" x-on:click="loadAssets()" class="font-semibold underline">Try again</button>
            </div>

            <div
                x-show="! loading && ! failed && assets.length === 0"
                x-cloak
                class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
            >
                No images match the current search and album filter.
            </div>

            <div
                x-show="! failed && assets.length > 0"
                class="grid grid-cols-3 gap-2 sm:grid-cols-5 md:grid-cols-7 lg:grid-cols-8 xl:grid-cols-10"
                role="radiogroup"
                aria-label="Media Library images"
            >
                <template x-for="asset in assets" x-bind:key="asset.uuid">
                    <button
                        type="button"
                        data-media-picker-tile
                        role="radio"
                        x-bind:aria-checked="state === asset.uuid"
                        x-bind:title="`${asset.label} — ${asset.width}×${asset.height}, ${asset.mime_type}`"
                        x-on:click="select(asset)"
                        x-on:keydown.right.prevent="moveFocus($event, 1)"
                        x-on:keydown.down.prevent="moveFocus($event, 1)"
                        x-on:keydown.left.prevent="moveFocus($event, -1)"
                        x-on:keydown.up.prevent="moveFocus($event, -1)"
                        class="group flex min-w-0 flex-col items-center gap-1 rounded-xl border p-2 text-left transition focus:outline-none focus:ring-2 focus:ring-primary-500"
                        x-bind:class="state === asset.uuid
                            ? 'border-primary-500 bg-primary-50 ring-2 ring-primary-500 dark:bg-primary-950/40'
                            : 'border-gray-200 bg-white hover:border-primary-300 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-primary-700 dark:hover:bg-gray-800'"
                    >
                        <span class="flex size-12 items-center justify-center overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-800">
                            <template x-if="asset.thumbnail_url">
                                <img x-bind:src="asset.thumbnail_url" alt="" loading="lazy" class="size-12 object-cover" />
                            </template>
                            <template x-if="! asset.thumbnail_url">
                                <span class="text-[10px] font-medium text-gray-500">No preview</span>
                            </template>
                        </span>
                        <span class="w-full truncate text-center text-xs font-medium text-gray-700 dark:text-gray-200" x-text="asset.label"></span>
                    </button>
                </template>
            </div>
        </div>

        <div class="flex flex-col gap-2 border-t border-gray-200 pt-3 text-sm sm:flex-row sm:items-center sm:justify-between dark:border-gray-700">
            <p class="text-gray-500 dark:text-gray-400">
                <span x-show="total > 0"><span x-text="from"></span>–<span x-text="to"></span> of <span x-text="total"></span></span>
                <span x-show="total === 0">0 images</span>
            </p>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    x-on:click="loadAssets(page - 1)"
                    x-bind:disabled="loading || page <= 1"
                    class="fi-btn fi-size-sm fi-color-gray disabled:cursor-not-allowed disabled:opacity-50"
                >Previous</button>
                <span class="min-w-20 text-center text-gray-600 dark:text-gray-300">
                    Page <span x-text="page"></span> of <span x-text="lastPage"></span>
                </span>
                <button
                    type="button"
                    x-on:click="loadAssets(page + 1)"
                    x-bind:disabled="loading || page >= lastPage"
                    class="fi-btn fi-size-sm fi-color-gray disabled:cursor-not-allowed disabled:opacity-50"
                >Next</button>
            </div>
        </div>
    </div>
</x-dynamic-component>
