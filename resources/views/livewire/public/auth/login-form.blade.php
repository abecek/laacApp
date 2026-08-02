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
        <div class="mb-4 rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            <p>{{ $errorMessage }}</p>

            @if ($needsActivation)
                <p class="mt-2">
                    <a
                        class="text-red-100 underline hover:text-red-50"
                        href="{{ public_route('verification.resend.show') }}"
                    >
                        Request a new activation link.
                    </a>
                </p>
            @endif

            @if ($needsAgreements)
                <p class="mt-2">
                    Review the updated agreements in the modal window to continue.
                </p>
            @endif
        </div>
    @endif

    @if ($needsTwoFactor)
        <form class="mt-6 space-y-5" wire:submit="verifyTwoFactor">
            <div class="rounded border border-stone-700 bg-stone-900/70 p-4 text-sm text-stone-300">
                {{ __('Open your authenticator app and enter the current 6-digit code. Authenticator apps do not send a push notification for TOTP.') }}
            </div>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">
                    {{ $useRecoveryCode ? __('Two-factor recovery code') : __('Authentication code') }}
                </span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="text"
                    wire:model="twoFactorCode"
                    autocomplete="one-time-code"
                    inputmode="{{ $useRecoveryCode ? 'text' : 'numeric' }}"
                >
                @error('twoFactorCode')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                        transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                >
                    {{ __('Verify and sign in') }}
                </button>
                <button class="text-sm text-amber-300 underline" type="button" wire:click="toggleTwoFactorMethod">
                    {{ $useRecoveryCode ? __('Use authenticator code') : __('Use a recovery code') }}
                </button>
                <button class="text-sm text-stone-400 underline" type="button" wire:click="cancelTwoFactor">
                    {{ __('Back to password login') }}
                </button>
            </div>

            <p class="text-sm text-stone-400">
                <a class="text-amber-300 underline hover:text-amber-200" href="{{ public_route('two-factor.recovery.show') }}">
                    {{ __('Lost your authenticator and recovery codes?') }}
                </a>
            </p>
        </form>
    @else
    <form class="mt-6 space-y-5" wire:submit="login">
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ $identifierLabel }}</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="text"
                wire:model="identifier"
                autocomplete="username"
            >
            @error('identifier')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Password</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="password"
                wire:model="password"
                autocomplete="current-password"
            >
            @error('password')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <p class="text-sm text-stone-400">
            Forgot your password?
            <a class="text-amber-300 underline hover:text-amber-200" href="{{ public_route('password.request') }}">
                Reset it here.
            </a>
        </p>

        <p class="text-sm text-stone-400">
            Lost access to your email?
            <a
                class="text-amber-300 underline hover:text-amber-200"
                href="{{ public_route('recovery-key.email-change.show') }}"
            >
                Use recovery key to change it.
            </a>
        </p>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Login" livewire />

        <div class="flex items-center gap-3">
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="login"
            >
                Login
            </button>

            <span class="text-sm text-stone-400" wire:loading wire:target="login">
                Checking credentials...
            </span>
        </div>
    </form>
    @endif

    @if ($needsAgreements)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="login-agreement-title"
        >
            <div class="max-h-[90vh] w-full max-w-2xl overflow-hidden rounded border border-stone-700 bg-stone-950 shadow-xl">
                <div class="flex items-start justify-between gap-4 border-b border-stone-800 p-4">
                    <div>
                        <h2 id="login-agreement-title" class="text-lg font-semibold text-amber-200">
                            Updated Required Agreements
                        </h2>
                        <p class="mt-1 text-sm text-stone-400">
                            You must accept the latest required agreements before logging in.
                        </p>
                    </div>

                    <button
                        class="text-sm font-semibold text-stone-400 transition hover:text-amber-200"
                        type="button"
                        wire:click="closeAgreementModal"
                    >
                        Close
                    </button>
                </div>

                <form class="flex max-h-[calc(90vh-5rem)] flex-col" wire:submit="acceptAgreements">
                    <div class="space-y-4 overflow-y-auto p-4">
                        @error('accepted_agreement_versions')
                            <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                                {{ $message }}
                            </div>
                        @enderror

                        @if ($missingRequiredAgreements === [])
                            <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                                This agreement flow has expired. Please log in again.
                            </div>
                        @endif

                        @foreach ($missingRequiredAgreements as $agreement)
                            <article class="rounded border border-stone-700 bg-stone-900/70 p-4">
                                <div>
                                    <h3 class="font-semibold text-stone-100">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                                        Required · Version {{ $agreement->version }}
                                    </p>
                                </div>

                                <div class="mt-4 max-h-64 overflow-y-auto rounded border border-stone-800 bg-stone-950 p-3">
                                    @include('themes.main.partials.content.body', [
                                        'body' => $agreement->body,
                                        'bodyFormat' => $agreement->bodyFormat,
                                        'emptyMessage' => 'Agreement content is empty.',
                                    ])
                                </div>

                                <label class="mt-4 flex gap-3 text-sm text-stone-300">
                                    <input
                                        class="mt-1 rounded border-stone-600 bg-stone-950 text-amber-400
                                            focus:ring-amber-300"
                                        type="checkbox"
                                        value="{{ $agreement->agreementVersionId }}"
                                        wire:model="acceptedAgreementIds"
                                    >
                                    <span>
                                        I accept {{ $agreement->title }} version {{ $agreement->version }}.
                                    </span>
                                </label>
                            </article>
                        @endforeach
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-stone-800 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <button
                            class="text-sm font-medium text-amber-300 transition hover:text-amber-200"
                            type="button"
                            wire:click="closeAgreementModal"
                        >
                            Back
                        </button>

                        <button
                            class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold
                                text-stone-950 transition hover:bg-amber-300 disabled:cursor-not-allowed
                                disabled:opacity-60"
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="acceptAgreements"
                        >
                            Accept Agreements
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
