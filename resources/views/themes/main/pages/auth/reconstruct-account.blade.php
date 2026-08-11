@php
    /** @var string $token */
    /** @var string|null $accountName */
    /** @var string|null $errorMessage */
    /** @var bool|null $isReconstructed */
    /** @var \Illuminate\Support\ViewErrorBag $errors */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Access',
        'title' => 'Recover Game Account',
        'description' => 'Set a new password to take over your existing game account.',
    ])

    @if (($isReconstructed ?? false) === true)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            Your account is ready. Use your account name and the new password to log in here and in the game.
        </div>
    @elseif ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @else
        <div class="rounded border border-stone-700 bg-stone-950/40 p-4 text-sm text-stone-200">
            Recovering game account <span class="font-semibold text-amber-200">{{ $accountName }}</span>.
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
                    <span class="font-semibold text-stone-200">New Password</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="password"
                        name="password"
                        autocomplete="new-password"
                    >
                    @error('password')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block text-sm">
                    <span class="font-semibold text-stone-200">Repeat New Password</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="password"
                        name="password_confirmation"
                        autocomplete="new-password"
                    >
                </label>
            </div>

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300"
                type="submit"
            >
                Recover Account
            </button>
        </form>
    @endif
</section>
