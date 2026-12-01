@php
    /** @var \App\Models\User $confirmationUser */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool|null $isConfirmed */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Confirm Password Change'),
        'description' => __('This page verifies the email link before applying the pending password change.'),
    ])

    @if (($isConfirmed ?? false) === true)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __('Your password has been changed.') }}
        </div>
    @elseif ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @else
        <div class="laac-panel text-sm text-laac-body">
            {{ __('Re-enter the new password requested for :email. LAAC needs it only for this request so the same credential can be written to the linked game account without storing reversible credential material.', ['email' => $confirmationUser->email]) }}
        </div>

        <form
            class="space-y-4"
            method="POST"
            action="{{ public_route('account.password.confirm', [$confirmationUser, $token]) }}"
        >
            @csrf

            <div>
                <label class="mb-1 block text-sm font-medium text-laac-strong" for="password">{{ __('New Password') }}</label>
                <input
                    class="laac-field w-full"
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    required
                >
                @error('password')
                    <p class="mt-1 text-sm text-laac-danger-marker">{{ $message }}</p>
                @enderror
            </div>

            <button
                class="laac-button"
                type="submit"
            >
                {{ __('Confirm Password Change') }}
            </button>
        </form>
    @endif
</section>
