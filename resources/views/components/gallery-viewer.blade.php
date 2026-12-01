@props(['albumTitle', 'photoCount'])

<dialog data-gallery-viewer aria-label="{{ __('Photo viewer') }}"
    class="laac-dialog m-auto w-fit max-w-[calc(100dvw-1rem)] bg-laac-canvas px-3 pb-3 select-none sm:px-6 sm:pb-6">
    <form method="dialog" class="flex items-center justify-between gap-3 py-2">
        <h2 tabindex="-1" autofocus class="min-w-0 truncate text-sm font-semibold outline-none" title="{{ $albumTitle }}">
            {{ $albumTitle }}
        </h2>
        <button type="submit" class="laac-button laac-button--secondary laac-button--compact shrink-0">
            {{ __('Close') }}
        </button>
    </form>
    <div class="relative">
        <div aria-live="polite">
            <img data-gallery-full alt="" draggable="false"
                class="mx-auto max-h-[calc(100dvh-5rem)] max-w-full rounded-md object-contain">
        </div>
        @if ($photoCount > 1)
            @include(public_theme_view('partials.gallery-step-buttons'))
        @endif
    </div>
</dialog>
