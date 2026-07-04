<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Account</h2>
        @auth
            <span
                class="inline-flex items-center gap-2 rounded border border-emerald-400/60 bg-emerald-950 px-2.5 py-1
                    text-xs font-semibold uppercase text-emerald-200 shadow-inner shadow-emerald-500/20"
                title="Logged in"
                aria-label="Account is logged in"
            >
                <span>Logged In</span>
                <svg
                    class="size-5 text-amber-200"
                    aria-hidden="true"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M12 3.5 18 6v5.25c0 3.7-2.35 7-6 9.25-3.65-2.25-6-5.55-6-9.25V6l6-2.5Z" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
            </span>
        @endauth
        @guest
            <span
                class="inline-flex items-center gap-2 rounded border border-red-400/60 bg-red-950 px-2.5 py-1
                    text-xs font-semibold uppercase text-red-200 shadow-inner shadow-red-500/20"
                title="Not logged in"
                aria-label="Account is not logged in"
            >
                <span>Guest</span>
                <svg
                    class="size-5 text-amber-200"
                    aria-hidden="true"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M12 3.5 18 6v5.25c0 3.7-2.35 7-6 9.25-3.65-2.25-6-5.55-6-9.25V6l6-2.5Z" />
                    <path d="m9.5 9.5 5 5" />
                    <path d="m14.5 9.5-5 5" />
                </svg>
            </span>
        @endguest
    </div>
    <div class="mt-4 space-y-3 text-sm text-stone-300">
        @guest
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ route('login.show') }}"
            >
                Login
            </a>
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ route('register.show') }}"
            >
                Register account
            </a>
        @endguest

        @auth
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ route('account.dashboard') }}"
            >
                My Account
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    class="block w-full rounded border border-stone-700 p-3 text-left hover:border-amber-300
                        hover:text-amber-300"
                    type="submit"
                >
                    Logout
                </button>
            </form>
        @endauth
    </div>
</section>

<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Server</h2>
    <div class="mt-4 space-y-3 text-sm text-stone-300">
        <div class="rounded border border-stone-700 p-3">Download box placeholder</div>
        <div class="rounded border border-stone-700 p-3">Server status placeholder</div>
        <a
            class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
            href="{{ route('server.rules') }}"
        >
            Server Rules
        </a>
    </div>
</section>
