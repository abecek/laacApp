<form class="space-y-5" wire:submit="submit">
    @if ($statusMessage !== null)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">{{ $statusMessage }}</div>
    @endif
    @if ($errorMessage !== null)
        <div class="rounded border border-red-700 bg-red-950/40 p-3 text-sm text-red-200">{{ $errorMessage }}</div>
    @endif
    <div class="rounded border border-amber-700 bg-amber-950/30 p-4 text-sm text-stone-300">
        {{ __('A valid request waits :minutes minutes. Your current 2FA remains active and your account email receives a cancellation link.', ['minutes' => $resetDelayMinutes]) }}
    </div>
    <label class="block text-sm">
        <span class="font-semibold text-stone-200">{{ __('Account recovery key') }}</span>
        <input class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 font-mono text-stone-100"
            type="text" wire:model="recoveryKey" autocomplete="off">
        @error('recoveryKey') <span class="mt-2 block text-xs text-red-300">{{ $message }}</span> @enderror
    </label>
    <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::TwoFactorRecovery" livewire />
    <button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950" type="submit"
        wire:loading.attr="disabled">{{ __('Request two-factor reset') }}</button>
</form>
