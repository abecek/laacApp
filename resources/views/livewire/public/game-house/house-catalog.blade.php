<div class="@container min-w-0 space-y-5">
    <form wire:submit="applyFilters" novalidate class="grid gap-3 rounded-lg border border-stone-700 bg-stone-900/60 p-4 sm:grid-cols-2">
        <label class="space-y-1 text-sm text-stone-300">
            <span>{{ __('House name') }}</span>
            <input wire:model="searchDraft" maxlength="64" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100">
        </label>
        <label class="space-y-1 text-sm text-stone-300">
            <span>{{ __('Town') }}</span>
            <select wire:model="townDraft" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100">
                <option value="">{{ __('All towns') }}</option>
                @foreach ($towns as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label class="space-y-1 text-sm text-stone-300">
            <span>{{ __('Type') }}</span>
            <select wire:model="typeDraft" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100">
                <option value="">{{ __('All types') }}</option>
                <option value="house">{{ __('House') }}</option><option value="guild_house">{{ __('Guild house') }}</option>
            </select>
        </label>
        <label class="space-y-1 text-sm text-stone-300">
            <span>{{ __('Status') }}</span>
            <select wire:model="stateDraft" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100">
                <option value="">{{ __('All statuses') }}</option>
                <option value="free">{{ __('Available') }}</option><option value="owned">{{ __('Occupied') }}</option>
                <option value="auction">{{ __('Open auction') }}</option>
            </select>
        </label>
        <div class="sm:col-span-2">
            @foreach (['searchDraft', 'townDraft', 'typeDraft', 'stateDraft'] as $field)
                @error($field)<p role="alert" class="mb-3 text-sm text-red-300">{{ $message }}</p>@enderror
            @endforeach
            <div class="flex flex-wrap gap-3">
                <x-forms.primary-button type="submit" wire:loading.attr="disabled">
                    {{ __('Apply filters') }}
                </x-forms.primary-button>
                <x-forms.primary-button type="button" wire:click="resetFilters" wire:loading.attr="disabled">
                    {{ __('Reset filters') }}
                </x-forms.primary-button>
            </div>
        </div>
    </form>
    <section id="house-results" aria-labelledby="house-results-heading" class="min-w-0 rounded-lg border border-stone-700 bg-stone-900/40">
        <div data-house-listing-toolbar class="flex min-w-0 flex-col gap-4 border-b border-stone-700 p-4 @lg:flex-row @lg:items-end @lg:justify-between">
            <h2 id="house-results-heading" class="font-semibold text-stone-100">
                {{ __('Houses') }}
                <span class="ml-2 rounded border border-stone-600 bg-stone-950 px-2 py-0.5 text-xs text-stone-300 tabular-nums">{{ number_format($houses->total()) }}</span>
            </h2>
            <div class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                <label class="min-w-0 space-y-1 text-sm text-stone-300">
                    <span>{{ __('Sort by') }}</span>
                    <select wire:model.live="sort" wire:loading.attr="disabled"
                        class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100 focus-visible:outline-2 focus-visible:outline-amber-300 disabled:opacity-50">
                        @foreach (['name' => 'Name', 'size_asc' => 'Size: smallest first', 'size_desc' => 'Size: largest first',
                            'price_asc' => 'Price: lowest first', 'price_desc' => 'Price: highest first',
                            'rent_asc' => 'Rent: lowest first', 'rent_desc' => 'Rent: highest first'] as $key => $label)
                            <option value="{{ $key }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                    @error('sort')<span role="alert" class="block text-red-300">{{ $message }}</span>@enderror
                </label>
                <label class="min-w-0 space-y-1 text-sm text-stone-300">
                    <span>{{ __('Per page') }}</span>
                    <select wire:model.live="perPage" wire:loading.attr="disabled"
                        class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 text-stone-100 focus-visible:outline-2 focus-visible:outline-amber-300 disabled:opacity-50">
                        @foreach (array_unique([25, 50, 100, max(1, min(100, $perPage))]) as $size)
                            <option value="{{ $size }}">{{ $size }}</option>
                        @endforeach
                    </select>
                    @error('perPage')<span role="alert" class="block text-red-300">{{ $message }}</span>@enderror
                </label>
            </div>
        </div>
        <div class="theme-scrollbar min-w-0 overflow-x-auto focus-visible:outline-2 focus-visible:outline-amber-300"
            tabindex="0" role="region" aria-label="{{ __('Houses') }}">
        <table class="w-full text-left text-sm text-stone-300">
            <thead class="bg-stone-800 text-stone-100"><tr>
                @foreach (['Name', 'Town', 'Status', 'Size', 'Price', 'Rent'] as $label)
                    <th class="px-4 py-3">{{ __($label) }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-stone-700">
                @forelse ($houses as $house)
                    <tr wire:key="house-{{ $house->id }}" class="even:bg-stone-800/40">
                        <td class="min-w-40 px-4 py-3 font-semibold text-amber-200"><a class="hover:text-amber-100" href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a></td>
                        <td class="px-4 py-3">{{ $presentation->getTown($house) }}</td>
                        <td class="px-4 py-3">{{ $presentation->getState($house) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">{{ number_format($house->size) }} sqm</td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">{{ $presentation->getPurchasePrice($house) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">{{ number_format($house->getEffectiveRent()) }} {{ __('gold') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-stone-400">{{ __('No houses found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @if ($houses->hasPages())
            <div class="p-4">
                {{ $houses->onEachSide(1)->links('themes.main.pagination.livewire', ['scrollTo' => '#house-results']) }}
            </div>
        @endif
    </section>
</div>
