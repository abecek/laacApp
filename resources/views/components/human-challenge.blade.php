@props([
    'purpose',
    'livewire' => false,
    'admin' => false,
])

@php
    /** @var \App\Application\Security\HumanChallengeConfiguration $configuration */
    $configuration = app(\App\Application\Security\HumanChallengeConfiguration::class);
    /** @var \App\Application\Security\HumanChallengePurposeConfiguration $purposeConfiguration */
    $purposeConfiguration = app(\App\Application\Security\HumanChallengePurposeConfiguration::class);
    $provider = $configuration->provider();
    $challengePurpose = $purpose instanceof \App\Domain\Security\HumanChallengePurpose
        ? $purpose
        : \App\Domain\Security\HumanChallengePurpose::from((string) $purpose);
    $isProtected = $purposeConfiguration->protects($challengePurpose);
    $turnstileLanguage = app(\App\Application\Security\TurnstileWidgetLanguage::class)
        ->resolve(app()->getLocale());
@endphp

@if ($isProtected && $provider === \App\Domain\Security\HumanChallengeProvider::Captcha)
    <div @class([
        'rounded border border-dashed border-laac-border bg-laac-canvas/60 p-4 text-sm text-laac-muted' => ! $admin,
        'laac-admin-human-challenge-placeholder' => $admin,
    ])>
        <h2 @class([
            'font-semibold text-laac-strong' => ! $admin,
            'laac-admin-human-challenge-placeholder-heading' => $admin,
        ])>
            {{ __('CAPTCHA Placeholder') }}
        </h2>
        <p @class([
            'mt-2' => ! $admin,
            'laac-admin-human-challenge-placeholder-body' => $admin,
        ])>
            {{ __('CAPTCHA is selected, but its provider integration is not implemented yet. This placeholder is not an active security check.') }}
        </p>
    </div>
@elseif ($isProtected && $provider === \App\Domain\Security\HumanChallengeProvider::Turnstile)
    <div
        @class([
            'space-y-2' => ! $admin,
            'laac-admin-human-challenge' => $admin,
        ])
        x-data="humanChallengeWidget({
            siteKey: @js($configuration->siteKey()),
            action: @js($challengePurpose->value),
            language: @js($turnstileLanguage),
        })"
        x-on:human-challenge-reset.window="resetFor($event.detail.purpose)"
    >
        <div
            @class([
                'min-h-[65px]' => ! $admin,
                'laac-admin-human-challenge-widget' => $admin,
            ])
            wire:ignore
            x-ref="widget"
        ></div>
        <p
            @class([
                'text-xs text-laac-danger-marker' => ! $admin,
                'laac-admin-human-challenge-error' => $admin,
            ])
            x-cloak
            x-show="loadFailed"
        >
            {{ __('Human verification could not be loaded. Check your connection and refresh the page.') }}
        </p>

        @if ($livewire)
            <input type="hidden" wire:model="humanChallengeToken" x-ref="token">
        @else
            <input type="hidden" name="humanChallengeToken" x-ref="token">
        @endif

        @if (isset($errors))
            @error('humanChallengeToken')
                <span @class([
                    'block text-xs text-laac-danger-marker' => ! $admin,
                    'laac-admin-human-challenge-error' => $admin,
                ])>
                    {{ $message }}
                </span>
            @enderror
        @endif
    </div>
@endif
