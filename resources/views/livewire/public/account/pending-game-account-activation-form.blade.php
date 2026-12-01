@php
    /** @var bool $activationPending */
@endphp

<div>
    @if ($activationPending || $statusMessage !== null)
        <div class="rounded border border-laac-accent-border-muted bg-laac-accent-surface/30 p-4">
        <h2 class="laac-section-label">{{ __('Game Account Activation') }}</h2>

        @if ($statusMessage !== null)
            <div class="mt-4 laac-feedback laac-state-success p-3 text-sm">
                {{ __($statusMessage) }}
            </div>
        @else
            <p class="mt-3 text-sm text-laac-body">
                {{ __('Your email is verified, but the reserved game account is still locked. This usually means the game database was unavailable during email verification.') }}
            </p>

            @if ($errorMessage !== null)
                <div class="mt-4 laac-feedback laac-state-danger p-3 text-sm">
                    {{ __($errorMessage) }}
                </div>
            @endif

            <form class="mt-4 space-y-4" wire:submit="activate">
                <label class="block text-sm">
                    <span class="laac-field-label">{{ __('Current password') }}</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="password"
                        wire:model="password"
                        autocomplete="current-password"
                    >
                    @error('password')
                        <span class="laac-field-error mt-2">{{ $message }}</span>
                    @enderror
                </label>

                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="activate"
                >
                    {{ __('Retry Game Account Activation') }}
                </button>
            </form>
        @endif
        </div>
    @endif
</div>
