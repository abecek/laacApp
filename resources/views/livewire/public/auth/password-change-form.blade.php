@php
    /** @var string|null $statusMessage */
    /** @var string|null $errorMessage */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            <p class="font-semibold text-laac-success-text">{{ __('Confirmation email sent.') }}</p>
            <p class="mt-2">
                {{ __('We sent a confirmation link to your email address.') }}
                <strong class="font-semibold text-laac-success-heading">
                    {{ __('Your password will change only after you confirm that link.') }}
                </strong>
            </p>
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="requestPasswordChange">
        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Current Password') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="password"
                wire:model="currentPassword"
                autocomplete="current-password"
            >
            @error('currentPassword')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('New Password') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                >
                @error('password')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Repeat New Password') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="password"
                    wire:model="passwordConfirmation"
                    autocomplete="new-password"
                >
                @error('passwordConfirmation')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="laac-panel laac-panel--inset p-3 text-sm text-laac-muted">
            {{ __('Your password will change only after you confirm the link sent to your email address.') }}
        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a
                class="laac-link text-sm font-medium"
                href="{{ public_route('account.security') }}"
            >
                {{ __('Back') }}
            </a>

            <div class="flex items-center gap-3 sm:justify-end">
                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="requestPasswordChange"
                >
                    {{ __('Send Confirmation Email') }}
                </button>

                <span class="text-sm text-laac-muted" wire:loading wire:target="requestPasswordChange">
                    {{ __('Sending confirmation...') }}
                </span>
            </div>
        </div>
    </form>
</div>
