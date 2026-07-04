@php
    /** @var string $identifierLabel */
    /** @var string|null $errorMessage */
    /** @var bool $needsActivation */
@endphp

<div>
    @if ($errorMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            <p>{{ $errorMessage }}</p>

            @if ($needsActivation)
                <p class="mt-2">
                    <a
                        class="text-red-100 underline hover:text-red-50"
                        href="{{ route('verification.resend.show') }}"
                    >
                        Request a new activation link.
                    </a>
                </p>
            @endif
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="login">
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ $identifierLabel }}</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="text"
                wire:model="identifier"
                autocomplete="username"
            >
            @error('identifier')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Password</span>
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

        <p class="text-sm text-stone-400">
            Forgot your password?
            <a class="text-amber-300 underline hover:text-amber-200" href="{{ route('password.request') }}">
                Reset it here.
            </a>
        </p>

        <div class="flex items-center gap-3">
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="login"
            >
                Login
            </button>

            <span class="text-sm text-stone-400" wire:loading wire:target="login">
                Checking credentials...
            </span>
        </div>
    </form>
</div>
