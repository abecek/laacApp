<form class="space-y-5" wire:submit="submit">
    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-3 text-sm">{{ $statusMessage }}</div>
    @endif
    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-3 text-sm">{{ $errorMessage }}</div>
    @endif
    <div class="rounded border border-laac-accent-border-muted bg-laac-accent-surface/30 p-4 text-sm text-laac-body">
        {{ __('A valid request waits :minutes minutes. Your current 2FA remains active and your account email receives a cancellation link.', ['minutes' => $resetDelayMinutes]) }}
    </div>
    <label class="block text-sm">
        <span class="laac-field-label">{{ __('Account recovery key') }}</span>
        <input class="laac-field mt-2 w-full font-mono"
            type="text" wire:model="recoveryKey" autocomplete="off">
        @error('recoveryKey') <span class="laac-field-error mt-2">{{ $message }}</span> @enderror
    </label>
    <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::TwoFactorRecovery" livewire />
    <button class="laac-button" type="submit"
        wire:loading.attr="disabled">{{ __('Request two-factor reset') }}</button>
</form>
