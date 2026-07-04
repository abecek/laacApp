<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Account</h2>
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
        <a class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300" href="#">
            Server Rules
        </a>
    </div>
</section>
