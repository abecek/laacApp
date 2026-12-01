@php
    /** @var bool $emailChangeEnabled */
    /** @var string $currentEmail */
    /** @var \App\Models\Auth\UserEmailChangeRequest|null $pendingEmailChange */
    /** @var \Illuminate\Support\Carbon|null $changeAvailableAt */
    $canRequestChange = $emailChangeEnabled && $pendingEmailChange === null && $changeAvailableAt === null;
@endphp

<div class="space-y-5">
    <p class="text-sm text-laac-body">
        {{ __('Current email:') }} <span class="font-semibold text-laac-text">{{ $currentEmail }}</span>
    </p>

    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-3 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    @error('emailChange')
        <div class="laac-feedback laac-state-danger p-3 text-sm">{{ $message }}</div>
    @enderror

    @if (! $emailChangeEnabled)
        <div class="laac-panel text-sm text-laac-body">
            {{ __('Email changes are disabled by application configuration.') }}
        </div>
    @elseif ($pendingEmailChange !== null)
        <div class="space-y-4 rounded border border-laac-accent-border-muted/70 bg-laac-accent-surface/20 p-4 text-sm text-laac-strong">
            <p>
                {{ __('A change to :email is waiting for confirmation.', ['email' => $pendingEmailChange->new_email]) }}
            </p>
            <p class="text-laac-muted">
                {{ __('Expires at :date.', ['date' => $pendingEmailChange->expires_at?->format('Y-m-d H:i:s T')]) }}
                {{ __('Your current email remains active.') }}
            </p>
            <button
                class="rounded border border-laac-destructive-fill px-4 py-2 font-semibold text-laac-destructive-hover transition hover:bg-laac-destructive-surface/40"
                type="button"
                wire:click="cancelPending({{ $pendingEmailChange->getKey() }})"
                wire:loading.attr="disabled"
                wire:target="cancelPending"
            >
                {{ __('Cancel Email Change') }}
            </button>
        </div>
    @elseif ($changeAvailableAt !== null)
        <div class="laac-panel text-sm text-laac-body">
            {{ __('Another email change can be requested after :date.', ['date' => $changeAvailableAt->format('Y-m-d H:i:s T')]) }}
        </div>
    @else
        <form class="space-y-5" wire:submit="requestChange" autocomplete="off">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('New email') }}</span>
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
                <span class="laac-field-label">{{ __('Confirm new email') }}</span>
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
                <span class="laac-field-label">{{ __('Current password') }}</span>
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

            <div class="flex flex-wrap items-center justify-between gap-3">
                @include(public_theme_view('partials.content.back-link'), [
                    'url' => public_route('account.security'),
                    'wrapperClass' => '',
                ])

                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="requestChange"
                >
                    {{ __('Send Confirmation') }}
                </button>
            </div>
        </form>
    @endif

    @unless ($canRequestChange)
        @include(public_theme_view('partials.content.back-link'), [
            'url' => public_route('account.security'),
        ])
    @endunless
</div>
