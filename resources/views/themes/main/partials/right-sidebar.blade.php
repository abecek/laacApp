<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
            {{ __('Account') }}
        </h2>
        @auth
            <span
                class="inline-flex items-center gap-2 rounded border border-emerald-400/60 bg-emerald-950 px-2.5 py-1
                    text-xs font-semibold uppercase text-emerald-200 shadow-inner shadow-emerald-500/20"
                title="{{ __('Logged in') }}"
                aria-label="{{ __('Account is logged in') }}"
            >
                <span>{{ __('Logged In') }}</span>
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
                title="{{ __('Not logged in') }}"
                aria-label="{{ __('Account is not logged in') }}"
            >
                <span>{{ __('Guest') }}</span>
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
                href="{{ public_route('login.show') }}"
            >
                {{ __('Login') }}
            </a>
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ public_route('register.show') }}"
            >
                {{ __('Register account') }}
            </a>
        @endguest

        @auth
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ public_route('account.dashboard') }}"
            >
                {{ __('My Account') }}
            </a>
            <form method="POST" action="{{ public_route('logout') }}">
                @csrf
                <button
                    class="block w-full rounded border border-stone-700 p-3 text-left hover:border-amber-300
                        hover:text-amber-300"
                    type="submit"
                >
                    {{ __('Logout') }}
                </button>
            </form>
        @endauth
    </div>
</section>

<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
        {{ __('Server') }}
    </h2>
    <div class="mt-4 space-y-3 text-sm text-stone-300">
        @if (app(\App\Application\Downloads\DownloadsPage::class)->isVisible())
            <a
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                href="{{ public_route('downloads.index') }}"
            >
                {{ __('Downloads') }}
            </a>
        @endif
        <a
            class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
            href="{{ public_route('server.rules') }}"
        >
            {{ __('Server Rules') }}
        </a>
        @if (config('gallery.enabled') && ! config('gallery.sidebar_enabled'))
            <a href="{{ public_route('gallery.index') }}"
                class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300">
                {{ __('Gallery') }}
            </a>
        @endif
    </div>
</section>

@if (! ($inMobileMenu ?? false) && config('gallery.enabled') && config('gallery.sidebar_enabled'))
    @include('themes.main.partials.gallery-sidebar')
@endif

@foreach ($publicNavigation['right_sidebar']['sections'] ?? [] as $panel)
    <section class="rounded border border-stone-700 bg-stone-900/90 p-4">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ $panel['label'] }}</h2>
        <div class="mt-4 text-sm text-stone-300">
            @include('themes.main.partials.navigation-links', ['links' => $panel['links']])
        </div>
    </section>
@endforeach
