<div @if ($pending !== []) wire:poll.2s="refreshResults" @endif>
    @if ($pending !== [])
        <p role="status" aria-live="polite" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">
            Waiting for game confirmation of {{ count($pending) }} kick request(s)…
        </p>
    @endif
</div>
