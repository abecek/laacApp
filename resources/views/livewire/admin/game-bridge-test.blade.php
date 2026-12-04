<div class="space-y-3" @if ($state === 'pending') wire:poll.2s="refreshResult" @endif>
    <x-filament::button wire:click="start" wire:loading.attr="disabled" :disabled="$state === 'pending'"
        icon="heroicon-o-signal">
        {{ $forItemShop ? 'Test Item Shop connection' : 'Run round-trip test' }}
    </x-filament::button>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        @if ($forItemShop && config('item-shop.delivery_backend') === 'globalevent')
            Checks the standalone parcel GlobalEvent heartbeat without sending a parcel.
        @elseif ($forItemShop)
            Checks the TFS round trip and delivery capabilities advertised by the Item Shop handler.
        @else
            Sends a harmless ping through the queue and waits for the running TFS Lua consumer.
            No player or guild data is changed.
        @endif
    </p>
    @if ($description !== '')
        <div role="status" aria-live="polite">
            <x-filament::badge :color="match ($state) {
                'success' => 'success', 'timeout', 'warning' => 'warning', 'error' => 'danger', default => 'info',
            }">
                {{ ucfirst($state) }}
            </x-filament::badge>
            <p class="mt-2 text-sm">{{ $description }}</p>
            @if ($operationId !== null)
                <p class="mt-1 break-all text-xs text-gray-500">Diagnostic ID: {{ $operationId }}</p>
            @endif
        </div>
    @endif
</div>
