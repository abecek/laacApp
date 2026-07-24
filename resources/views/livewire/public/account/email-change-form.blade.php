@php
    /** @var bool $emailChangeEnabled */
    /** @var string $currentEmail */
    /** @var \App\Models\Auth\UserEmailChangeRequest|null $pendingEmailChange */
    /** @var \Illuminate\Support\Carbon|null $changeAvailableAt */
@endphp

<div class="space-y-5">
    <p class="text-sm text-stone-300">
        Current email: <span class="font-semibold text-stone-100">{{ $currentEmail }}</span>
    </p>

    @if ($statusMessage !== null)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-3 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @endif

    @if (! $emailChangeEnabled)
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
            Email changes are disabled by application configuration.
        </div>
    @elseif ($pendingEmailChange !== null)
        <div class="space-y-4 rounded border border-amber-700/70 bg-amber-950/20 p-4 text-sm text-stone-200">
            <p>
                A change to <span class="font-semibold text-stone-100">{{ $pendingEmailChange->new_email }}</span>
                is waiting for confirmation.
            </p>
            <p class="text-stone-400">
                Expires at {{ $pendingEmailChange->expires_at?->format('Y-m-d H:i:s T') }}.
                Your current email remains active.
            </p>
            <button
                class="rounded border border-red-400 px-4 py-2 font-semibold text-red-300 transition hover:bg-red-950/40"
                type="button"
                wire:click="cancelPending({{ $pendingEmailChange->getKey() }})"
                wire:loading.attr="disabled"
                wire:target="cancelPending"
            >
                Cancel Email Change
            </button>
        </div>
    @elseif ($changeAvailableAt !== null)
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
            Another email change can be requested after {{ $changeAvailableAt->format('Y-m-d H:i:s T') }}.
        </div>
    @else
        <form class="space-y-5" wire:submit="requestChange">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">New email</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="email"
                    wire:model="newEmail"
                    autocomplete="email"
                >
                @error('newEmail')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Confirm new email</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="email"
                    wire:model="newEmailConfirmation"
                    autocomplete="email"
                >
                @error('newEmailConfirmation')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Current password</span>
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

            <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::EmailChangeRequest" livewire />

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a
                    class="text-sm font-medium text-amber-300 transition hover:text-amber-200"
                    href="{{ public_route('account.security') }}"
                >
                    Back
                </a>
                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                        transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="requestChange"
                >
                    Send Confirmation
                </button>
            </div>
        </form>
    @endif
</div>
