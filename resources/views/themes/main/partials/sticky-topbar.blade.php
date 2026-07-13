<nav class="sticky top-0 z-30 border-b border-stone-700 bg-stone-900/95 shadow-lg shadow-black/20 backdrop-blur">
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
        <div class="flex flex-wrap items-center gap-3 font-medium text-stone-200">
            <a class="hover:text-amber-300" href="{{ route('home') }}">Home</a>
            <a class="hover:text-amber-300" href="#">Downloads</a>
            <a class="hover:text-amber-300" href="#">Community</a>
            <a class="hover:text-amber-300" href="{{ auth()->check() ? route('account.support.index') : route('support.index') }}">Support</a>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="rounded border border-stone-700 px-3 py-1 text-stone-300">
                Online players: placeholder
            </div>

            <details class="group relative">
                <summary
                    class="flex cursor-pointer list-none items-center gap-2 rounded border border-stone-700 px-3 py-1
                        text-stone-300 hover:border-amber-300 hover:text-amber-300"
                >
                    <span aria-hidden="true">🇬🇧</span>
                    <span class="sr-only">Selected language:</span>
                    <span>EN</span>
                </summary>

                <div
                    class="absolute right-0 mt-2 min-w-36 rounded border border-stone-700 bg-stone-950 p-2 shadow-xl
                        shadow-black/30"
                >
                    <a
                        class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-stone-200
                            hover:bg-stone-800 hover:text-amber-300"
                        href="#"
                    >
                        <span aria-hidden="true">🇬🇧</span>
                        <span>English</span>
                    </a>
                    <a
                        class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-stone-200
                            hover:bg-stone-800 hover:text-amber-300"
                        href="#"
                    >
                        <span aria-hidden="true">🇵🇱</span>
                        <span>Polski</span>
                    </a>
                    <a
                        class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-stone-200
                            hover:bg-stone-800 hover:text-amber-300"
                        href="#"
                    >
                        <span aria-hidden="true">🇧🇷</span>
                        <span>Português BR</span>
                    </a>
                </div>
            </details>
        </div>
    </div>
</nav>
