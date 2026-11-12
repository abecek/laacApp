<div class="space-y-3" @if ($state === 'pending') wire:poll.2s="refreshResult" @endif>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Reloads this guild's current database state into the running TFS engine. It does not change membership
        in SQL or disconnect players. Use a test guild while validating the engine extension.
    </p>
    <x-filament::button wire:click="start" wire:loading.attr="disabled" :disabled="$state === 'pending'">
        Refresh in TFS
    </x-filament::button>
    @if ($description !== '')
        <div role="status" aria-live="polite">
            <x-filament::badge :color="match ($state) {
                'success' => 'success', 'timeout' => 'warning', 'error' => 'danger', default => 'info',
            }">{{ ucfirst($state) }}</x-filament::badge>
            <p class="mt-2 text-sm">{{ $description }}</p>
            <p class="mt-1 break-all text-xs text-gray-500">Command ID: {{ $operationId }}</p>
        </div>
    @endif
</div>
