<div class="space-y-5 rounded border border-stone-700 bg-stone-900/80 p-5">
    @if ($statusMessage !== null)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="rounded border border-red-700 bg-red-950/40 p-3 text-sm text-red-200">{{ $errorMessage }}</div>
    @endif

    @if (! $featureEnabled)
        <p class="text-sm text-stone-300">{{ __('Two-factor authentication is currently disabled.') }}</p>
    @elseif ($generatedRecoveryCodes !== [])
        <div class="rounded border border-amber-400 bg-amber-950/30 p-4">
            <h2 class="font-semibold text-amber-200">{{ __('Store these recovery codes now') }}</h2>
            <p class="mt-2 text-sm text-stone-300">{{ __('Each code works once. They will not be shown again.') }}</p>
            <ul class="mt-4 grid gap-2 font-mono text-sm text-amber-100 sm:grid-cols-2">
                @foreach ($generatedRecoveryCodes as $recoveryCode)
                    <li class="rounded border border-stone-700 bg-stone-950 p-2">{{ $recoveryCode }}</li>
                @endforeach
            </ul>
        </div>
    @elseif (! $isEnabled && ! $setupActive)
        @if ($required)
            <div class="rounded border border-amber-700 bg-amber-950/30 p-3 text-sm text-amber-100">
                {{ __('Two-factor authentication is required before you can continue using your account.') }}
            </div>
        @endif
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ __('Current password') }}</span>
            <input class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2" type="password"
                wire:model="password" autocomplete="current-password">
            @error('password') <span class="mt-2 block text-xs text-red-300">{{ $message }}</span> @enderror
        </label>
        <button class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950"
            type="button" wire:click="beginSetup" wire:loading.attr="disabled">
            {{ __('Start two-factor setup') }}
        </button>
    @elseif (! $isEnabled && $setupActive)
        <div class="grid gap-5 md:grid-cols-[auto_1fr]">
            @if ($qrCodeDataUri !== null)
                <img class="rounded bg-white p-3" src="{{ $qrCodeDataUri }}" alt="{{ __('Authenticator QR code') }}">
            @endif
            <div class="space-y-3 text-sm text-stone-300">
                <p>{{ __('Scan this QR code with Google Authenticator, Microsoft Authenticator, Aegis, 2FAS, or another TOTP app.') }}</p>
                <p>{{ __('No push notification is sent. Open the app and enter its current 6-digit code.') }}</p>
                <p><span class="text-stone-400">{{ __('Manual secret:') }}</span>
                    <code class="break-all text-amber-200">{{ $setupSecret }}</code></p>
            </div>
        </div>
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ __('Authentication code') }}</span>
            <input class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2" type="text"
                wire:model="setupCode" inputmode="numeric" autocomplete="one-time-code">
            @error('setupCode') <span class="mt-2 block text-xs text-red-300">{{ $message }}</span> @enderror
        </label>
        <div class="flex gap-3">
            <button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950" type="button"
                wire:click="confirmSetup" wire:loading.attr="disabled">{{ __('Enable two-factor authentication') }}</button>
            <button class="rounded border border-stone-600 px-4 py-2 text-sm text-stone-300" type="button"
                wire:click="cancelSetup">{{ __('Cancel') }}</button>
        </div>
    @else
        <div class="rounded border border-emerald-700 bg-emerald-950/30 p-3 text-sm text-emerald-100">
            {{ __('Authenticator-app two-factor authentication is enabled.') }}
        </div>
        <p class="text-sm text-stone-400">
            {{ __('To regenerate recovery codes or disable 2FA, confirm your password and current factor.') }}
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ __('Current password') }}</span>
                <input class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2" type="password"
                    wire:model="password" autocomplete="current-password">
                @error('password') <span class="mt-2 block text-xs text-red-300">{{ $message }}</span> @enderror
            </label>
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ $useRecoveryCode ? __('Two-factor recovery code') : __('Authentication code') }}</span>
                <input class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2" type="text"
                    wire:model="proofCode" autocomplete="one-time-code">
                @error('proofCode') <span class="mt-2 block text-xs text-red-300">{{ $message }}</span> @enderror
            </label>
        </div>
        <label class="flex items-center gap-2 text-sm text-stone-300">
            <input type="checkbox" wire:model.live="useRecoveryCode"> {{ __('Use a recovery code instead') }}
        </label>
        <div class="flex flex-wrap gap-3">
            <button class="rounded border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-200" type="button"
                wire:click="regenerateRecoveryCodes" wire:loading.attr="disabled">{{ __('Generate new recovery codes') }}</button>
            @if (! $required)
                <button class="rounded border border-red-500 px-4 py-2 text-sm font-semibold text-red-200" type="button"
                    wire:click="disable" wire:confirm="{{ __('Disable two-factor authentication?') }}"
                    wire:loading.attr="disabled">{{ __('Disable two-factor authentication') }}</button>
            @endif
        </div>
    @endif
</div>
