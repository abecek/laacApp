@php
    /** @var \Illuminate\Support\ViewErrorBag $errors */

    $needsActivation = $errors->first('email') === \App\Application\Auth\RequestPublicUserPasswordReset::ACTIVE_UNVERIFIED_MESSAGE;
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Access'),
        'title' => __('Forgot Password'),
        'description' => __('Request a reset link for an eligible active account.'),
    ])

    @if (session('status') !== null)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ session('status') }}
        </div>
    @endif

    @if ($needsActivation)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            <p>{{ __('Your account is waiting for email activation.') }}</p>

            <p class="mt-2">
                <a
                    class="text-laac-danger-heading underline hover:text-laac-danger-heading"
                    href="{{ public_route('verification.resend.show') }}"
                >
                    {{ __('Request a new activation link.') }}
                </a>
            </p>
        </div>
    @endif

    <form class="space-y-5" method="POST" action="{{ public_route('password.email') }}">
        @csrf

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Email') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="email"
                name="email"
                value="{{ old('email') }}"
                autocomplete="email"
            >
            @error('email')
                @unless ($needsActivation)
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @endunless
            @enderror
        </label>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::PasswordResetRequest" />

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a class="laac-link text-sm font-medium" href="{{ public_route('login.show') }}">
                {{ __('Back') }}
            </a>

            <button
                class="laac-button"
                type="submit"
            >
                {{ __('Send Reset Link') }}
            </button>
        </div>
    </form>
</section>
