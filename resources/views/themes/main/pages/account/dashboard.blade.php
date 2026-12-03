@php
    /** @var \App\Models\User $user */
    /** @var \App\Models\Auth\UserEmailChangeRequest|null $pendingEmailChange */
    /** @var \App\Models\Auth\UserRecoveryKeyChangeRequest|null $pendingRecoveryKeyChange */

    $hasActiveRecoveryKey = $user->getRawOriginal('recovery_key_hash') !== null
        && $user->getRawOriginal('recovery_key_revoked_at') === null;

    $statusTranslationKey = match ($user->status) {
        \App\Domain\Auth\PublicUserStatus::PendingEmailVerification => 'Pending email verification',
        \App\Domain\Auth\PublicUserStatus::Active => 'Active',
        \App\Domain\Auth\PublicUserStatus::Suspended => 'Suspended',
        \App\Domain\Auth\PublicUserStatus::Banned => 'Banned',
        \App\Domain\Auth\PublicUserStatus::Deleted => 'Deleted',
    };
@endphp

<section class="space-y-6">
    @if (session('status'))
        <p role="status" class="laac-feedback laac-state-success p-4">
            {{ session('status') }}
        </p>
    @endif
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('My Account'),
        'description' => null,
    ])

    <x-public.shop-balance :balance="$shopPoints" :currency="$shopCurrency" />

    @if ($user->hasVerifiedEmail() && config('game-houses.mode') === 'read_write'
        && config('game-houses.enabled'))
        <livewire:public.game-house.account-house-warnings />
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <div class="laac-panel">
            <h2 class="laac-section-label">
                {{ __('Identity') }}
            </h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Nickname') }}</dt>
                    <dd class="text-right text-laac-text">{{ $user->nickname }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Email') }}</dt>
                    <dd class="text-right text-laac-text">{{ $user->email }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Premium') }}</dt>
                    <dd class="text-right text-laac-text">
                        @if ($gameAccount->hasActivePremium === null)
                            {{ __('Unknown') }}
                        @elseif ($gameAccount->hasActivePremium)
                            {{ __('Active') }}
                        @else
                            {{ __('Inactive') }}
                        @endif
                    </dd>
                </div>
                @if ($pendingEmailChange !== null)
                    <div class="flex justify-between gap-4">
                        <dt class="text-laac-muted">{{ __('Email change') }}</dt>
                        <dd class="text-right text-laac-text">{{ __('Change pending') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-laac-muted">{{ __('New email') }}</dt>
                        <dd class="text-right text-laac-text">
                            <span class="block">{{ $pendingEmailChange->new_email }}</span>
                            <span class="block text-laac-muted">
                                {{ __('Confirmation expires at :date', [
                                    'date' => $pendingEmailChange->expires_at->format('Y-m-d H:i:s T'),
                                ]) }}
                            </span>
                        </dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Status') }}</dt>
                    <dd class="text-right text-laac-text">
                        {{ __($statusTranslationKey) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Country') }}</dt>
                    <dd class="text-right text-laac-text">{{ $user->country_code }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-laac-muted">{{ __('Recovery key') }}</dt>
                    <dd class="text-right text-laac-text">
                        @if ($pendingRecoveryKeyChange !== null)
                            {{ __('Change pending') }}
                        @else
                            {{ $hasActiveRecoveryKey
                                ? __('Generated')
                                : __('Not generated') }}
                        @endif
                    </dd>
                </div>
                @if ($pendingRecoveryKeyChange !== null)
                    <div class="flex justify-between gap-4">
                        <dt class="text-laac-muted">{{ __('New recovery key') }}</dt>
                        <dd class="text-right text-laac-text">
                            {{ __('Will be generated at :date', [
                                'date' => $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T'),
                            ]) }}
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="laac-panel">
            <h2 class="laac-section-label">
                {{ __('Security') }}
            </h2>
            <div class="mt-4 space-y-3 text-sm text-laac-body">
                <a
                    class="block rounded border border-laac-border p-3 hover:border-laac-accent hover:text-laac-accent"
                    href="{{ public_route('account.profile.edit') }}"
                >
                    {{ __('Edit Profile') }}
                </a>
                <a
                    class="block rounded border border-laac-border p-3 hover:border-laac-accent hover:text-laac-accent"
                    href="{{ public_route('account.agreement-preferences') }}"
                >
                    {{ __('Agreement Preferences') }}
                </a>
                <a
                    class="block rounded border border-laac-border p-3 hover:border-laac-accent hover:text-laac-accent"
                    href="{{ public_route('account.security') }}"
                >
                    {{ __('Account Security') }}
                </a>
                <a
                    class="block rounded border border-laac-border p-3 hover:border-laac-accent hover:text-laac-accent"
                    href="{{ public_route('account.support.index') }}"
                >
                    {{ __('Support Tickets') }}
                </a>
            </div>
        </div>
    </div>

    @include(public_theme_view('partials.account.game-account-summary'))
    @if (config('game-houses.enabled'))
        <livewire:public.game-house.account-houses />
        <livewire:public.game-house.account-house-bids />
    @endif
    <livewire:public.account.character-image-form />
    @if (config('game-guilds.enabled'))
        <livewire:public.game-guild.account-guilds />
        <livewire:public.game-guild.guild-member-change-form />
    @endif
</section>
