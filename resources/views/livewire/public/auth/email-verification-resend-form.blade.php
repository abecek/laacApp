@php
    /** @var string|null $statusMessage */
    /** @var string|null $rateLimitMessage */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($rateLimitMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $rateLimitMessage }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="resend">
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Email</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="email"
                wire:model="email"
                autocomplete="email"
            >
            @error('email')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-400">
            CAPTCHA will be connected before public registration is enabled for production traffic.
        </div>

        <div class="flex items-center gap-3">
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="resend"
            >
                Send Activation Link
            </button>

            <span class="text-sm text-stone-400" wire:loading wire:target="resend">
                Sending...
            </span>
        </div>
    </form>
</div>
