@php
    /** @var \App\Models\User $verificationUser */
    /** @var string $token */
    /** @var string|null $errorMessage */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Verify Email and Activate Game Account'),
        'description' => __('Confirm your current password to unlock the reserved game account after verifying this email.'),
    ])

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    <div class="laac-panel text-sm text-laac-body">
        {{ __('Until this confirmation succeeds, the account name remains reserved in the game database but cannot be used to sign in to the game. The password is used only during this request and is not stored reversibly.') }}
    </div>

    <form
        class="space-y-4"
        method="POST"
        action="{{ public_route('verification.confirm', [$verificationUser, $token]) }}"
    >
        @csrf

        <label class="block text-sm" for="password">
            <span class="laac-field-label">{{ __('Current password') }}</span>
            <input
                class="laac-field mt-2 w-full"
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
            >
            @error('password')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <button
            class="laac-button"
            type="submit"
        >
            {{ __('Verify and Activate') }}
        </button>
    </form>
</section>
