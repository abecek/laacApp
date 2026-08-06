@php
    /** @var \App\Models\User $confirmationUser */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool|null $isConfirmed */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Confirm Password Change',
        'description' => 'This page verifies the email link before applying the pending password change.',
    ])

    @if (($isConfirmed ?? false) === true)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            Your password has been changed.
        </div>
    @elseif ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @else
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
            Re-enter the new password requested for {{ $confirmationUser->email }}. LAAC needs it only for this
            request so the same credential can be written to the linked game account without storing reversible
            credential material.
        </div>

        <form
            class="space-y-4"
            method="POST"
            action="{{ public_route('account.password.confirm', [$confirmationUser, $token]) }}"
        >
            @csrf

            <div>
                <label class="mb-1 block text-sm font-medium text-stone-200" for="password">New Password</label>
                <input
                    class="w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100"
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    required
                >
                @error('password')
                    <p class="mt-1 text-sm text-red-300">{{ $message }}</p>
                @enderror
            </div>

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300"
                type="submit"
            >
                Confirm Password Change
            </button>
        </form>
    @endif
</section>
