@php
    /** @var string $identifierLabel */
    /** @var string|null $errorMessage */
    /** @var bool $needsActivation */
    /** @var bool $needsAgreements */
    /** @var string|null $statusMessage */
    /** @var list<int> $acceptedAgreementIds */
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $missingRequiredAgreements */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            <p>{{ __($errorMessage) }}</p>

            @if ($needsActivation)
                <p class="mt-2">
                    <a
                        class="text-laac-danger-heading underline hover:text-laac-danger-heading"
                        href="{{ public_route('verification.resend.show') }}"
                    >
                        {{ __('Request a new activation link.') }}
                    </a>
                </p>
            @endif

            @if ($needsAgreements)
                <p class="mt-2">
                    {{ __('Review the updated agreements in the modal window to continue.') }}
                </p>
            @endif
        </div>
    @endif

    @if ($needsTwoFactor)
        <form class="mt-6 space-y-5" wire:submit="verifyTwoFactor">
            <div class="laac-panel text-sm text-laac-body">
                {{ __('Open your authenticator app and enter the current 6-digit code. Authenticator apps do not send a push notification for TOTP.') }}
            </div>

            <label class="block text-sm">
                <span class="laac-field-label">
                    {{ $useRecoveryCode ? __('Two-factor recovery code') : __('Authentication code') }}
                </span>
                <input
                    class="laac-field mt-2 w-full"
                    type="text"
                    wire:model="twoFactorCode"
                    autocomplete="one-time-code"
                    inputmode="{{ $useRecoveryCode ? 'text' : 'numeric' }}"
                >
                @error('twoFactorCode')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                >
                    {{ __('Verify and sign in') }}
                </button>
                <button class="text-sm text-laac-accent underline" type="button" wire:click="toggleTwoFactorMethod">
                    {{ $useRecoveryCode ? __('Use authenticator code') : __('Use a recovery code') }}
                </button>
                <button class="text-sm text-laac-muted underline" type="button" wire:click="cancelTwoFactor">
                    {{ __('Back to password login') }}
                </button>
            </div>

            <p class="text-sm text-laac-muted">
                <a class="laac-link underline" href="{{ public_route('two-factor.recovery.show') }}">
                    {{ __('Lost your authenticator and recovery codes?') }}
                </a>
            </p>
        </form>
    @else
    <form class="mt-6 space-y-5" wire:submit="login">
        <label class="block text-sm">
            <span class="laac-field-label">{{ __($identifierLabel) }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="text"
                wire:model="identifier"
                autocomplete="username"
                @error('identifier') aria-invalid="true" aria-describedby="login-identifier-error" @enderror
            >
            @error('identifier')
                <span id="login-identifier-error" class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Password') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="password"
                wire:model="password"
                autocomplete="current-password"
                @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror
            >
            @error('password')
                <span id="login-password-error" class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <p class="text-sm text-laac-muted">
            {{ __('Forgot your password?') }}
            <a class="laac-link underline" href="{{ public_route('password.request') }}">
                {{ __('Reset it here.') }}
            </a>
        </p>

        <p class="text-sm text-laac-muted">
            {{ __('Lost access to your email?') }}
            <a
                class="laac-link underline"
                href="{{ public_route('recovery-key.email-change.show') }}"
            >
                {{ __('Use recovery key to change it.') }}
            </a>
        </p>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Login" livewire />

        <div class="flex items-center gap-3">
            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="login"
            >
                {{ __('Login') }}
            </button>

            <span class="text-sm text-laac-muted" wire:loading wire:target="login">
                {{ __('Checking credentials...') }}
            </span>
        </div>
    </form>
    @endif

    @if ($needsAgreements)
        <div
            class="laac-dialog-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="login-agreement-title"
        >
            <div class="laac-dialog laac-dialog--document max-h-[90vh]">
                <div class="laac-dialog-document-header">
                    <div>
                        <h2 id="login-agreement-title" class="laac-dialog-title">
                            {{ __('Updated Required Agreements') }}
                        </h2>
                        <p class="mt-1 text-sm text-laac-muted">
                            {{ __('You must accept the latest required agreements before logging in.') }}
                        </p>
                    </div>

                    <button
                        class="laac-dialog-dismiss text-sm font-semibold"
                        type="button"
                        wire:click="closeAgreementModal"
                    >
                        {{ __('Close') }}
                    </button>
                </div>

                <form class="flex max-h-[calc(90vh-5rem)] flex-col" wire:submit="acceptAgreements">
                    <div class="space-y-4 overflow-y-auto p-4">
                        @error('accepted_agreement_versions')
                            <div class="laac-feedback laac-state-danger p-4 text-sm">
                                {{ $message }}
                            </div>
                        @enderror

                        @if ($missingRequiredAgreements === [])
                            <div class="laac-feedback laac-state-danger p-4 text-sm">
                                {{ __('This agreement flow has expired. Please log in again.') }}
                            </div>
                        @endif

                        @foreach ($missingRequiredAgreements as $agreement)
                            <article class="laac-panel">
                                <div>
                                    <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                                        {{ __('Required') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
                                    </p>
                                </div>

                                <div class="mt-4 max-h-64 overflow-y-auto rounded border border-laac-border-soft bg-laac-canvas p-3">
                                    @include(public_theme_view('partials.content.body'), [
                                        'body' => $agreement->body,
                                        'bodyFormat' => $agreement->bodyFormat,
                                        'emptyMessage' => 'Agreement content is empty.',
                                    ])
                                </div>

                                <label class="mt-4 flex gap-3 text-sm text-laac-body">
                                    <input
                                        class="mt-1 rounded border-laac-border-strong bg-laac-canvas text-laac-accent-strong
                                            focus:ring-laac-accent"
                                        type="checkbox"
                                        value="{{ $agreement->agreementVersionId }}"
                                        wire:model="acceptedAgreementIds"
                                    >
                                    <span>
                                        {{ __('I accept :title version :version.', ['title' => $agreement->title, 'version' => $agreement->version]) }}
                                    </span>
                                </label>
                            </article>
                        @endforeach
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-laac-border-soft p-4 sm:flex-row sm:items-center sm:justify-between">
                        <button
                            class="text-sm font-medium text-laac-accent transition hover:text-laac-accent-text"
                            type="button"
                            wire:click="closeAgreementModal"
                        >
                            {{ __('Back') }}
                        </button>

                        <button
                            class="laac-button"
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="acceptAgreements"
                        >
                            {{ __('Accept Agreements') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
