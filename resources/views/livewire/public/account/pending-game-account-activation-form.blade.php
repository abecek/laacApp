@php
    /** @var bool $activationPending */
@endphp

<div>
    @if ($activationPending || $statusMessage !== null)
        <div class="rounded border border-amber-700 bg-amber-950/30 p-4">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Game Account Activation</h2>

        @if ($statusMessage !== null)
            <div class="mt-4 rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">
                {{ $statusMessage }}
            </div>
        @else
            <p class="mt-3 text-sm text-stone-300">
                Your email is verified, but the reserved game account is still locked. This usually means the game
                database was unavailable during email verification.
            </p>

            @if ($errorMessage !== null)
                <div class="mt-4 rounded border border-red-800 bg-red-950/40 p-3 text-sm text-red-100">
                    {{ $errorMessage }}
                </div>
            @endif

            <form class="mt-4 space-y-4" wire:submit="activate">
                <label class="block text-sm">
                    <span class="font-semibold text-stone-200">Current password</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="password"
                        wire:model="password"
                        autocomplete="current-password"
                    >
                    @error('password')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                </label>

                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                        transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="activate"
                >
                    Retry Game Account Activation
                </button>
            </form>
        @endif
        </div>
    @endif
</div>
