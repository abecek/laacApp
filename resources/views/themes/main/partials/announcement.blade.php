@if ($publicAnnouncement)
    @php
        $toneClasses = match ($publicAnnouncement['tone']) {
            'success' => 'laac-state-success',
            'warning' => 'laac-state-warning',
            'danger' => 'laac-state-danger',
            default => 'laac-state-info',
        };
    @endphp

    <div
        class="laac-feedback rounded-none border-x-0 border-t-0 p-0 {{ $toneClasses }}"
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
                    class="rounded px-2 py-1 font-semibold hover:bg-current/10"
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
