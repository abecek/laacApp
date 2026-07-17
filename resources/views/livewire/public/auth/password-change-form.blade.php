@php
    /** @var string|null $statusMessage */
    /** @var string|null $errorMessage */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            <p class="font-semibold text-emerald-200">Confirmation email sent.</p>
            <p class="mt-2">
                We sent a confirmation link to your email address.
                <strong class="font-semibold text-emerald-50">
                    Your password will change only after you confirm that link.
                </strong>
            </p>
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="requestPasswordChange">
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Current Password</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="password"
                wire:model="currentPassword"
                autocomplete="current-password"
            >
            @error('currentPassword')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">New Password</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="password"
                    wire:model="password"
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
                    wire:model="passwordConfirmation"
                    autocomplete="new-password"
                >
                @error('passwordConfirmation')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-400">
            Your password will change only after you confirm the link sent to your email address.
        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a
                class="text-sm font-medium text-amber-300 transition hover:text-amber-200"
                href="{{ public_route('account.security') }}"
            >
                Back
            </a>

            <div class="flex items-center gap-3 sm:justify-end">
                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                        transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="requestPasswordChange"
                >
                    Send Confirmation Email
                </button>

                <span class="text-sm text-stone-400" wire:loading wire:target="requestPasswordChange">
                    Sending confirmation...
                </span>
            </div>
        </div>
    </form>
</div>
