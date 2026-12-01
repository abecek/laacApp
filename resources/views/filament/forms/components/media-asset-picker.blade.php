@php
    use Illuminate\Support\Str;

    $statePath = $getStatePath();
    $modeStatePath = Str::beforeLast($statePath, '.').'.selection_mode';
    $dialogComponentKey = $getDialogComponentKey();
    // Filament gives lazily rendered tabs different keys during the AJAX request.
    $componentKey = $dialogComponentKey ?? $getKey();
    $dialog = $dialogComponentKey !== null;
    $dialogId = $dialog ? 'media-library-'.str_replace('.', '-', $statePath) : null;
    $canEdit = ! $isDisabled();
    $albumOptions = $canEdit ? $getAlbumOptions() : [];
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($statePath)),
            @if ($dialog)
                mode: null,
            @else
                mode: $wire.$entangle(@js($modeStatePath)),
            @endif
            dialogId: @js($dialogId),
            canEdit: @js($canEdit),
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
                if (! this.canEdit) return

                if (this.dialogId) {
                    this.$watch('state', uuid => {
                        if (this.selected?.uuid !== uuid) this.loadSelected()
                    })
                    await this.loadSelected()
                    return
                }

                await Promise.all([this.loadAssets(), this.loadSelected()])
            },
            async loadAssets(page = this.page) {
                if (! this.canEdit) return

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

                const uuid = this.state
                const asset = await $wire.callSchemaComponentMethod(
                    @js($componentKey),
                    'loadSelectedAsset',
                    { uuid },
                )
                if (uuid === this.state) this.selected = asset
            },
            scheduleSearch() {
                clearTimeout(this.searchTimer)
                this.searchTimer = setTimeout(() => this.loadAssets(1), 300)
            },
            select(asset) {
                this.state = asset.uuid
                this.selected = asset

                if (this.dialogId) {
                    this.$dispatch('close-modal', { id: this.dialogId })
                } else {
                    this.mode = 'library'
                }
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
        x-on:media-picker-refresh.window="if (! dialogId) loadAssets(1)"
        class="space-y-4"
    >
        @if ($dialog)
            @include('filament.forms.components.media-asset-picker-selection')

            <x-filament::modal :id="$dialogId" width="5xl">
                <x-slot name="heading">{{ __('Choose an image from the Media Library') }}</x-slot>
                <x-slot name="trigger">
                    <x-filament::button
                        type="button"
                        color="gray"
                        size="sm"
                        aria-haspopup="dialog"
                        :aria-controls="$dialogId"
                        :disabled="$isDisabled()"
                        x-on:click="loadAssets(1)"
                    >
                        {{ __('Choose from Media Library') }}
                    </x-filament::button>
                </x-slot>

                <div class="space-y-4">
                    @include('filament.forms.components.media-asset-picker-grid')
                </div>
            </x-filament::modal>
        @else
            @include('filament.forms.components.media-asset-picker-grid')
        @endif
    </div>
</x-dynamic-component>
