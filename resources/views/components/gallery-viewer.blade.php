@props(['albumTitle', 'photoCount'])

<dialog data-gallery-viewer aria-label="{{ __('Photo viewer') }}"
    class="m-auto w-fit max-w-[calc(100dvw-1rem)] rounded-lg border border-stone-700 bg-stone-950
        px-3 pb-3 text-stone-100 shadow-xl outline-none select-none backdrop:bg-black/80 sm:px-6 sm:pb-6">
    <form method="dialog" class="flex items-center justify-between gap-3">
        <h2 tabindex="-1" autofocus class="min-w-0 truncate text-sm font-semibold outline-none" title="{{ $albumTitle }}">
            {{ $albumTitle }}
        </h2>
        <button type="submit" class="min-h-11 shrink-0 cursor-pointer rounded px-2 text-sm font-medium
            text-stone-300 hover:text-amber-300 focus-visible:outline-2 focus-visible:-outline-offset-2
            focus-visible:outline-amber-300">
            {{ __('Close') }}
        </button>
    </form>
    <div class="relative">
        <div aria-live="polite">
            <img data-gallery-full alt="" draggable="false"
                class="mx-auto max-h-[calc(100dvh-5rem)] max-w-full rounded-md object-contain">
        </div>
        @if ($photoCount > 1)
            @include('themes.main.partials.gallery-step-buttons')
        @endif
    </div>
</dialog>
