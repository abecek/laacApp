<div>
    @if ($statusMessage !== null)
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="submit" novalidate>
        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Recovery key') }}</span>
            <input
                class="laac-field mt-2 w-full font-mono"
                type="text"
                wire:model="recoveryKey"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                required
                minlength="{{ \App\Application\Account\RecoveryKeyFormat::MAX_LENGTH }}"
                maxlength="{{ \App\Application\Account\RecoveryKeyFormat::MAX_LENGTH }}"
                pattern="{{ \App\Application\Account\RecoveryKeyFormat::HTML_PATTERN }}"
                placeholder="{{ \App\Application\Account\RecoveryKeyFormat::PLACEHOLDER }}"
            >
            @error('recoveryKey')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('New email') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="email"
                wire:model="newEmail"
                autocomplete="email"
            >
            @error('newEmail')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Confirm new email') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="email"
                wire:model="newEmailConfirmation"
                autocomplete="email"
            >
            @error('newEmailConfirmation')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::RecoveryKeyEmailChange" livewire />

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a class="laac-link text-sm font-medium" href="{{ public_route('login.show') }}">
                {{ __('Back') }}
            </a>

            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="submit"
            >
                {{ __('Change email address') }}
            </button>
        </div>
    </form>
</div>
