@php
    /** @var \App\Models\User $verificationUser */
    /** @var string $token */
    /** @var string|null $errorMessage */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Verify Email and Activate Game Account',
        'description' => 'Confirm your current password to unlock the reserved game account after verifying this email.',
    ])

    @if ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @endif

    <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
        Until this confirmation succeeds, the account name remains reserved in the game database but cannot be used
        to sign in to the game. The password is used only during this request and is not stored reversibly.
    </div>

    <form
        class="space-y-4"
        method="POST"
        action="{{ public_route('verification.confirm', [$verificationUser, $token]) }}"
    >
        @csrf

        <label class="block text-sm" for="password">
            <span class="font-semibold text-stone-200">Current password</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
            >
            @error('password')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <button
            class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                transition hover:bg-amber-300"
            type="submit"
        >
            Verify and Activate
        </button>
    </form>
</section>
