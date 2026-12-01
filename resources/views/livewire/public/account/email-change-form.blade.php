@php
    /** @var bool $emailChangeEnabled */
    /** @var string $currentEmail */
    /** @var \App\Models\Auth\UserEmailChangeRequest|null $pendingEmailChange */
    /** @var \Illuminate\Support\Carbon|null $changeAvailableAt */
@endphp

<div class="space-y-5">
    <p class="text-sm text-laac-body">
        Current email: <span class="font-semibold text-laac-text">{{ $currentEmail }}</span>
    </p>

    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-3 text-sm">
            {{ $errorMessage }}
        </div>
    @endif

    @if (! $emailChangeEnabled)
        <div class="laac-panel text-sm text-laac-body">
            Email changes are disabled by application configuration.
        </div>
    @elseif ($pendingEmailChange !== null)
        <div class="space-y-4 rounded border border-laac-accent-border-muted/70 bg-laac-accent-surface/20 p-4 text-sm text-laac-strong">
            <p>
                A change to <span class="font-semibold text-laac-text">{{ $pendingEmailChange->new_email }}</span>
                is waiting for confirmation.
            </p>
            <p class="text-laac-muted">
                Expires at {{ $pendingEmailChange->expires_at?->format('Y-m-d H:i:s T') }}.
                Your current email remains active.
            </p>
            <button
                class="rounded border border-laac-destructive-fill px-4 py-2 font-semibold text-laac-destructive-hover transition hover:bg-laac-destructive-surface/40"
                type="button"
                wire:click="cancelPending({{ $pendingEmailChange->getKey() }})"
                wire:loading.attr="disabled"
                wire:target="cancelPending"
            >
                Cancel Email Change
            </button>
        </div>
    @elseif ($changeAvailableAt !== null)
        <div class="laac-panel text-sm text-laac-body">
            Another email change can be requested after {{ $changeAvailableAt->format('Y-m-d H:i:s T') }}.
        </div>
    @else
        <form class="space-y-5" wire:submit="requestChange" autocomplete="off">
            <label class="block text-sm">
                <span class="laac-field-label">New email</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="email"
                    wire:model="newEmail"
                >
                @error('newEmail')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">Confirm new email</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="email"
                    wire:model="newEmailConfirmation"
                >
                @error('newEmailConfirmation')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">Current password</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="password"
                    wire:model="currentPassword"
                    autocomplete="new-password"
                >
                @error('currentPassword')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::EmailChangeRequest" livewire />

            <div class="flex flex-col sm:flex-row sm:justify-end">
                <button
                    class="laac-button"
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
