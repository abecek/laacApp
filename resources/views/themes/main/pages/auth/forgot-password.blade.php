@php
    /** @var \Illuminate\Support\ViewErrorBag $errors */

    $needsActivation = $errors->first('email') === \App\Application\Auth\RequestPublicUserPasswordReset::ACTIVE_UNVERIFIED_MESSAGE;
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Access',
        'title' => 'Forgot Password',
        'description' => 'Request a reset link for an eligible active account.',
    ])

    @if (session('status') !== null)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    @if ($needsActivation)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            <p>Your account is waiting for email activation.</p>

            <p class="mt-2">
                <a
                    class="text-red-100 underline hover:text-red-50"
                    href="{{ public_route('verification.resend.show') }}"
                >
                    Request a new activation link.
                </a>
            </p>
        </div>
    @endif

    <form class="space-y-5" method="POST" action="{{ public_route('password.email') }}">
        @csrf

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Email</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="email"
                name="email"
                value="{{ old('email') }}"
                autocomplete="email"
            >
            @error('email')
                @unless ($needsActivation)
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @endunless
            @enderror
        </label>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-400">
            CAPTCHA will be connected before public registration is enabled for production traffic.
        </div>

        <button
            class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                transition hover:bg-amber-300"
            type="submit"
        >
            Send Reset Link
        </button>
    </form>
</section>
