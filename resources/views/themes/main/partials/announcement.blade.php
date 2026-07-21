@if ($publicAnnouncement)
    @php
        $toneClasses = match ($publicAnnouncement['tone']) {
            'success' => 'border-emerald-600/70 bg-emerald-950/90 text-emerald-100',
            'warning' => 'border-amber-500/70 bg-amber-950/90 text-amber-100',
            'danger' => 'border-red-600/70 bg-red-950/90 text-red-100',
            default => 'border-sky-600/70 bg-sky-950/90 text-sky-100',
        };
    @endphp

    <div
        class="border-b {{ $toneClasses }}"
        @if ($publicAnnouncement['dismissible'])
            x-data="{ visible: true }"
            x-show="visible"
        @endif
    >
        <div class="mx-auto flex w-full max-w-7xl items-start gap-3 px-4 py-3 text-sm">
            <div class="min-w-0 flex-1">
                @if ($publicAnnouncement['title'])
                    <p class="font-semibold">{{ $publicAnnouncement['title'] }}</p>
                @endif
                <p>{{ $publicAnnouncement['message'] }}</p>
                @if ($publicAnnouncement['url'] && $publicAnnouncement['link_label'])
                    <a
                        class="mt-1 inline-block font-semibold underline decoration-current/50 underline-offset-2 hover:no-underline"
                        href="{{ $publicAnnouncement['url'] }}"
                    >
                        {{ $publicAnnouncement['link_label'] }}
                    </a>
                @endif
            </div>
            @if ($publicAnnouncement['dismissible'])
                <button
                    class="rounded px-2 py-1 font-semibold hover:bg-white/10"
                    type="button"
                    x-on:click="visible = false"
                    aria-label="{{ __('Dismiss announcement') }}"
                >
                    &times;
                </button>
            @endif
        </div>
    </div>
@endif
