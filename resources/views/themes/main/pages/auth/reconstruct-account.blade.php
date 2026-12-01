@php
    /** @var string $token */
    /** @var string|null $accountName */
    /** @var string|null $errorMessage */
    /** @var bool|null $isReconstructed */
    /** @var \Illuminate\Support\ViewErrorBag $errors */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account Access',
        'title' => 'Recover Game Account',
        'description' => 'Set a new password to take over your existing game account.',
    ])

    @if (($isReconstructed ?? false) === true)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            Your account is ready. Use your account name and the new password to log in here and in the game.
        </div>
    @elseif ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ $errorMessage }}
        </div>
    @else
        <div class="laac-panel laac-panel--inset text-sm text-laac-strong">
            Recovering game account <span class="font-semibold text-laac-accent-text">{{ $accountName }}</span>.
            The new password applies to this website and to the game.
        </div>

        <form
            class="space-y-5"
            method="POST"
            action="{{ public_route('game-account.reconstruct.store', ['token' => $token]) }}"
        >
            @csrf

            <div class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm">
                    <span class="laac-field-label">New Password</span>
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
                    <span class="laac-field-label">Repeat New Password</span>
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
                Recover Account
            </button>
        </form>
    @endif
</section>
