@php
    /** @var string|null $statusMessage */
    /** @var string|null $rateLimitMessage */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($rateLimitMessage !== null)
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            {{ $rateLimitMessage }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="resend">
        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Email') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="email"
                wire:model="email"
                autocomplete="email"
            >
            @error('email')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::EmailVerificationResend" livewire />

        <div class="flex items-center gap-3">
            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="resend"
            >
                {{ __('Send Activation Link') }}
            </button>

            <span class="text-sm text-laac-muted" wire:loading wire:target="resend">
                {{ __('Sending...') }}
            </span>
        </div>
    </form>
</div>
