<footer class="border-t border-stone-800 bg-stone-950">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-2 px-4 py-6 text-sm text-stone-400 sm:flex-row sm:items-center sm:justify-between">
        <p>{{ config('app.name', 'LAAC Account Maker') }}</p>
        @if ($publicNavigation['footer'] ?? [])
            <nav class="flex flex-wrap gap-x-4 gap-y-2" aria-label="{{ __('Footer navigation') }}">
                @foreach ($publicNavigation['footer'] as $item)
                    <a
                        class="hover:text-amber-300"
                        href="{{ $item['url'] }}"
                        @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                    >
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        @else
            <p>{{ __('Theme foundation placeholder') }}</p>
        @endif
    </div>
</footer>
