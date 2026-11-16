<x-filament-panels::page>
    @php($status = $this->metricsStatus)
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-2">
                <p>Collection: {{ $status['enabled'] ? 'Enabled' : 'Disabled' }} · {{ $status['state'] }}</p>
                <p>Last source measurement:
                    {{ $status['checked_at'] ? gmdate('Y-m-d H:i:s', $status['checked_at']) . ' UTC' : 'Unavailable' }}
                </p>
                <p>Last collector result: {{ $status['collector'] }}</p>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-3">
                <label for="metrics-range">Period</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="metrics-range" wire:model.live="range">
                        <option value="1h">Last hour</option>
                        <option value="6h">Last 6 hours</option>
                        <option value="24h">Last 24 hours</option>
                        <option value="7d">Last 7 days</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button wire:click="$refresh">Refresh</x-filament::button>
                <x-filament::button color="gray" wire:click="export('json')" wire:loading.attr="disabled">
                    Export JSON
                </x-filament::button>
                <x-filament::button color="gray" wire:click="export('csv')" wire:loading.attr="disabled">
                    Export CSV
                </x-filament::button>
            </div>
        </div>
        <p class="mt-4 text-sm text-gray-500">
            UTC. Gaps mean missing measurements, not zero activity. Counts show bucket peaks, not totals.
            Applied/rejected counters cover overlapping 60-second windows; this is not a full event history.
            Refreshing this page reads only the LAAC database, never TFS.
        </p>
    </x-filament::section>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        @foreach (['queue', 'age', 'duration', 'work'] as $kind)
            @livewire(\App\Filament\Widgets\GameBridgeMetricsChart::class,
                ['kind' => $kind, 'range' => $range], key($kind . '-' . $range . '-' . ($status['checked_at'] ?? 0)))
        @endforeach
    </div>
</x-filament-panels::page>
