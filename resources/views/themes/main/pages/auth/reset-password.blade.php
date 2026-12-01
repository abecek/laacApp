@php
    /** @var \App\Models\User $resetUser */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool|null $isReset */
    /** @var \Illuminate\Support\ViewErrorBag $errors */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Access'),
        'title' => __('Reset Password'),
        'description' => __('Choose a new password after opening the reset link from your email.'),
    ])

    @if (($isReset ?? false) === true)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __('Your password has been reset. You can now log in with the new password.') }}
        </div>
    @elseif ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @else
        <form class="space-y-5" method="POST" action="{{ public_route('password.update', [$resetUser, $token]) }}">
            @csrf

            <div class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm">
                    <span class="laac-field-label">{{ __('New Password') }}</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="password"
                        name="password"
                        autocomplete="new-password"
                    >
                    @error('password')
                        <span class="laac-field-error mt-2">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block text-sm">
                    <span class="laac-field-label">{{ __('Repeat New Password') }}</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="password"
                        name="password_confirmation"
                        autocomplete="new-password"
                    >
                </label>
            </div>

            <button
                class="laac-button"
                type="submit"
            >
                Reset Password
            </button>
        </form>
    @endif
</section>
