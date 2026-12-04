@php
    $canStartSetup = $featureEnabled && $generatedRecoveryCodes === [] && ! $isEnabled && ! $setupActive;
@endphp

<div class="space-y-5">
    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-3 text-sm">{{ $errorMessage }}</div>
    @endif

    @if (! $featureEnabled)
        <p class="text-sm text-laac-body">{{ __('Two-factor authentication is currently disabled.') }}</p>
    @elseif ($generatedRecoveryCodes !== [])
        <div class="rounded border border-laac-accent-strong bg-laac-accent-surface/30 p-4">
            <h2 class="font-semibold text-laac-accent-text">{{ __('Store these recovery codes now') }}</h2>
            <p class="mt-2 text-sm text-laac-body">{{ __('Each code works once. They will not be shown again.') }}</p>
            <ul class="mt-4 grid gap-2 font-mono text-sm text-laac-accent-heading sm:grid-cols-2">
                @foreach ($generatedRecoveryCodes as $recoveryCode)
                    <li class="rounded border border-laac-border bg-laac-canvas p-2">{{ $recoveryCode }}</li>
                @endforeach
            </ul>
        </div>
    @elseif ($canStartSetup)
        @if ($required)
            <div class="rounded border border-laac-accent-border-muted bg-laac-accent-surface/30 p-3 text-sm text-laac-accent-heading">
                {{ __('Two-factor authentication is required before you can continue using your account.') }}
            </div>
        @endif
        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Current password') }}</span>
            <input class="laac-field mt-2 w-full" type="password"
                wire:model="password" autocomplete="current-password">
            @error('password') <span class="laac-field-error mt-2">{{ $message }}</span> @enderror
        </label>
        <div class="flex flex-wrap items-center justify-between gap-3">
            @include(public_theme_view('partials.content.back-link'), [
                'url' => public_route('account.security'),
                'wrapperClass' => '',
            ])

            <button class="laac-button"
                type="button" wire:click="beginSetup" wire:loading.attr="disabled">
                {{ __('Start two-factor setup') }}
            </button>
        </div>
    @elseif (! $isEnabled && $setupActive)
        <div class="grid gap-5 md:grid-cols-[auto_1fr]">
            @if ($qrCodeDataUri !== null)
                <img width="224" height="224" class="rounded bg-laac-qr-surface p-3"
                    src="{{ $qrCodeDataUri }}" alt="{{ __('Authenticator QR code') }}">
            @endif
            <div class="space-y-3 text-sm text-laac-body">
                <p>{{ __('Scan this QR code with Google Authenticator, Microsoft Authenticator, Aegis, 2FAS, or another TOTP app.') }}</p>
                <p>{{ __('No push notification is sent. Open the app and enter its current 6-digit code.') }}</p>
                <p><span class="text-laac-muted">{{ __('Manual secret:') }}</span>
                    <code class="break-all text-laac-accent-text">{{ $setupSecret }}</code></p>
            </div>
        </div>
        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Authentication code') }}</span>
            <input class="laac-field mt-2 w-full" type="text"
                wire:model="setupCode" inputmode="numeric" autocomplete="one-time-code">
            @error('setupCode') <span class="laac-field-error mt-2">{{ $message }}</span> @enderror
        </label>
        <div class="flex gap-3">
            <button class="laac-button" type="button"
                wire:click="confirmSetup" wire:loading.attr="disabled">{{ __('Enable two-factor authentication') }}</button>
            <button class="rounded border border-laac-border-strong px-4 py-2 text-sm text-laac-body" type="button"
                wire:click="cancelSetup">{{ __('Cancel') }}</button>
        </div>
    @else
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ __('Authenticator-app two-factor authentication is enabled.') }}
        </div>
        <p class="text-sm text-laac-muted">
            {{ __('To regenerate recovery codes or disable 2FA, confirm your password and current factor.') }}
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Current password') }}</span>
                <input class="laac-field mt-2 w-full" type="password"
                    wire:model="password" autocomplete="current-password">
                @error('password') <span class="laac-field-error mt-2">{{ $message }}</span> @enderror
            </label>
            <label class="block text-sm">
                <span class="laac-field-label">{{ $useRecoveryCode ? __('Two-factor recovery code') : __('Authentication code') }}</span>
                <input class="laac-field mt-2 w-full" type="text"
                    wire:model="proofCode" autocomplete="one-time-code">
                @error('proofCode') <span class="laac-field-error mt-2">{{ $message }}</span> @enderror
            </label>
        </div>
        <label class="flex items-center gap-2 text-sm text-laac-body">
            <input type="checkbox" wire:model.live="useRecoveryCode"> {{ __('Use a recovery code instead') }}
        </label>
        <div class="flex flex-wrap gap-3">
            <button class="rounded border border-laac-accent-strong px-4 py-2 text-sm font-semibold text-laac-accent-text" type="button"
                wire:click="regenerateRecoveryCodes" wire:loading.attr="disabled">{{ __('Generate new recovery codes') }}</button>
            @if (! $required)
                <button class="rounded border border-laac-destructive-fill px-4 py-2 text-sm font-semibold text-laac-destructive-text" type="button"
                    wire:click="disable" wire:confirm="{{ __('Disable two-factor authentication?') }}"
                    wire:loading.attr="disabled">{{ __('Disable two-factor authentication') }}</button>
            @endif
        </div>
    @endif

    @unless ($canStartSetup)
        @include(public_theme_view('partials.content.back-link'), [
            'url' => public_route('account.security'),
        ])
    @endunless
</div>
