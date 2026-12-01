<section class="laac-panel laac-utility-panel">
    <div class="laac-account-summary">
        <h2 class="laac-section-label laac-utility-title">
            {{ __('Account') }}
        </h2>
        @auth
            <span
                class="laac-badge laac-session-badge--signed-in uppercase"
                title="{{ __('Logged in') }}"
                aria-label="{{ __('Account is logged in') }}"
            >
                <span>{{ __('Logged In') }}</span>
                <svg
                    class="size-5"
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
                class="laac-badge uppercase"
                title="{{ __('Not logged in') }}"
                aria-label="{{ __('Account is not logged in') }}"
            >
                <span>{{ __('Guest') }}</span>
                <svg
                    class="size-5"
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
    <div class="mt-4 space-y-3 text-sm text-laac-body">
        @guest
            <a
                class="laac-nav-card laac-account-login"
                href="{{ public_route('login.show') }}"
                @if (public_current_link(public_route('login.show'))) aria-current="page" @endif
            >
                {{ __('Login') }}
            </a>
            <a
                class="laac-nav-card laac-account-register"
                href="{{ public_route('register.show') }}"
                @if (public_current_link(public_route('register.show'))) aria-current="page" @endif
            >
                {{ __('Register account') }}
            </a>
        @endguest

        @auth
            <a
                class="laac-nav-card"
                href="{{ public_route('account.dashboard') }}"
            >
                {{ __('My Account') }}
            </a>
            <form method="POST" action="{{ public_route('logout') }}">
                @csrf
                <button
                    class="laac-account-logout"
                    type="submit"
                >
                    {{ __('Logout') }}
                </button>
            </form>
        @endauth
    </div>
</section>

<section class="laac-panel laac-utility-panel">
    <h2 class="laac-section-label laac-utility-title">
        {{ __('Server') }}
    </h2>
    <div class="mt-4 space-y-3 text-sm text-laac-body">
        @if (app(\App\Application\Downloads\DownloadsPage::class)->isVisible())
            <a
                class="laac-nav-card"
                href="{{ public_route('downloads.index') }}"
                @if (public_current_link(public_route('downloads.index'))) aria-current="page" @endif
            >
                {{ __('Downloads') }}
            </a>
        @endif
        <a
            class="laac-nav-card"
            href="{{ public_route('server.rules') }}"
            @if (public_current_link(public_route('server.rules'))) aria-current="page" @endif
        >
            {{ __('Server Rules') }}
        </a>
        @if (config('gallery.enabled') && ! config('gallery.sidebar_enabled'))
            <a href="{{ public_route('gallery.index') }}"
                class="laac-nav-card">
                {{ __('Gallery') }}
            </a>
        @endif
    </div>
</section>

@if (($showGalleryInSidebar ?? true) && ! ($inMobileMenu ?? false)
    && config('gallery.enabled') && config('gallery.sidebar_enabled'))
    @include(public_theme_view('partials.gallery-sidebar'))
@endif

@foreach ($publicNavigation['right_sidebar']['sections'] ?? [] as $panel)
    <section class="laac-panel laac-utility-panel">
        <h2 class="laac-section-label laac-utility-title">{{ $panel['label'] }}</h2>
        <div class="mt-4 text-sm text-laac-body">
            @include(public_theme_view('partials.navigation-links'), ['links' => $panel['links']])
        </div>
    </section>
@endforeach
