<div class="@container min-w-0 space-y-5">
    <form wire:submit="applyFilters" novalidate class="laac-panel grid gap-3 sm:grid-cols-2">
        <label class="space-y-1 text-sm text-laac-body">
            <span>{{ __('House name') }}</span>
            <input wire:model="searchDraft" maxlength="64" class="laac-field block w-full">
        </label>
        <label class="space-y-1 text-sm text-laac-body">
            <span>{{ __('Town') }}</span>
            <select wire:model="townDraft" class="laac-field block w-full">
                <option value="">{{ __('All towns') }}</option>
                @foreach ($towns as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label class="space-y-1 text-sm text-laac-body">
            <span>{{ __('Type') }}</span>
            <select wire:model="typeDraft" class="laac-field block w-full">
                <option value="">{{ __('All types') }}</option>
                <option value="house">{{ __('House') }}</option><option value="guild_house">{{ __('Guild house') }}</option>
            </select>
        </label>
        <label class="space-y-1 text-sm text-laac-body">
            <span>{{ __('Status') }}</span>
            <select wire:model="stateDraft" class="laac-field block w-full">
                <option value="">{{ __('All statuses') }}</option>
                <option value="free">{{ __('Available') }}</option><option value="owned">{{ __('Occupied') }}</option>
                <option value="auction">{{ __('Open auction') }}</option>
            </select>
        </label>
        <div class="sm:col-span-2">
            @foreach (['searchDraft', 'townDraft', 'typeDraft', 'stateDraft'] as $field)
                @error($field)<p role="alert" class="mb-3 text-sm text-laac-danger-marker">{{ $message }}</p>@enderror
            @endforeach
            <div class="flex flex-wrap gap-3">
                <x-forms.primary-button type="submit" wire:loading.attr="disabled">
                    {{ __('Apply filters') }}
                </x-forms.primary-button>
                <x-forms.primary-button type="button" wire:click="resetFilters" wire:loading.attr="disabled" variant="secondary">
                    {{ __('Reset filters') }}
                </x-forms.primary-button>
            </div>
        </div>
    </form>
    <section id="house-results" aria-labelledby="house-results-heading" class="min-w-0 rounded-lg border border-laac-border bg-laac-surface/40">
        <div data-house-listing-toolbar class="flex min-w-0 flex-col gap-4 border-b border-laac-border p-4 @lg:flex-row @lg:items-end @lg:justify-between">
            <h2 id="house-results-heading" class="font-semibold text-laac-heading">
                {{ __('Houses') }}
                <span class="ml-2 rounded border border-laac-border-strong bg-laac-canvas px-2 py-0.5 text-xs text-laac-body tabular-nums">{{ number_format($houses->total()) }}</span>
            </h2>
            <div class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                <label class="min-w-0 space-y-1 text-sm text-laac-body">
                    <span>{{ __('Sort by') }}</span>
                    <select wire:model.live="sort" wire:loading.attr="disabled"
                        class="laac-field block w-full disabled:opacity-50">
                        @foreach (['name' => 'Name', 'size_asc' => 'Size: smallest first', 'size_desc' => 'Size: largest first',
                            'price_asc' => 'Price: lowest first', 'price_desc' => 'Price: highest first',
                            'rent_asc' => 'Rent: lowest first', 'rent_desc' => 'Rent: highest first'] as $key => $label)
                            <option value="{{ $key }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                    @error('sort')<span role="alert" class="block text-laac-danger-marker">{{ $message }}</span>@enderror
                </label>
                <label class="min-w-0 space-y-1 text-sm text-laac-body">
                    <span>{{ __('Per page') }}</span>
                    <select wire:model.live="perPage" wire:loading.attr="disabled"
                        class="laac-field block w-full disabled:opacity-50">
                        @foreach (array_unique([25, 50, 100, max(1, min(100, $perPage))]) as $size)
                            <option value="{{ $size }}">{{ $size }}</option>
                        @endforeach
                    </select>
                    @error('perPage')<span role="alert" class="block text-laac-danger-marker">{{ $message }}</span>@enderror
                </label>
            </div>
        </div>
        <div class="theme-scrollbar min-w-0 overflow-x-auto focus-visible:outline-2 focus-visible:outline-laac-accent"
            tabindex="0" role="region" aria-label="{{ __('Houses') }}">
        <table class="laac-table w-full text-left text-sm text-laac-body">
            <thead><tr>
                @foreach (['Name', 'Town', 'Status', 'Size', 'Price', 'Rent'] as $label)
                    <th>{{ __($label) }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-laac-border">
                @forelse ($houses as $house)
                    <tr wire:key="house-{{ $house->id }}" class="even:bg-laac-raised/40">
                        <td class="min-w-40 font-semibold text-laac-accent-text"><a class="hover:text-laac-accent-heading" href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a></td>
                        <td>{{ $presentation->getTown($house) }}</td>
                        <td>{{ $presentation->getState($house) }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ number_format($house->size) }} sqm</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $presentation->getPurchasePrice($house) }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ number_format($house->getEffectiveRent()) }} {{ __('gold') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-laac-muted">{{ __('No houses found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @if ($houses->hasPages())
            <div class="p-4">
                {{ $houses->onEachSide(1)->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#house-results']) }}
            </div>
        @endif
    </section>
</div>
