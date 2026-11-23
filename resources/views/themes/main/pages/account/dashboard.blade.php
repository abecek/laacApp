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
        <p role="status" class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-emerald-200">
            {{ session('status') }}
        </p>
    @endif
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Account'),
        'title' => __('My Account'),
        'description' => null,
    ])

    @if ($user->hasVerifiedEmail() && config('game-houses.mode') === 'read_write'
        && config('game-houses.enabled'))
        <livewire:public.game-house.account-house-warnings />
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                {{ __('Identity') }}
            </h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Nickname') }}</dt>
                    <dd class="text-right text-stone-100">{{ $user->nickname }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Email') }}</dt>
                    <dd class="text-right text-stone-100">{{ $user->email }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Premium') }}</dt>
                    <dd class="text-right text-stone-100">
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
                        <dt class="text-stone-400">{{ __('Email change') }}</dt>
                        <dd class="text-right text-stone-100">{{ __('Change pending') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-stone-400">{{ __('New email') }}</dt>
                        <dd class="text-right text-stone-100">
                            <span class="block">{{ $pendingEmailChange->new_email }}</span>
                            <span class="block text-stone-400">
                                {{ __('Confirmation expires at :date', [
                                    'date' => $pendingEmailChange->expires_at->format('Y-m-d H:i:s T'),
                                ]) }}
                            </span>
                        </dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Status') }}</dt>
                    <dd class="text-right text-stone-100">
                        {{ __($statusTranslationKey) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Country') }}</dt>
                    <dd class="text-right text-stone-100">{{ $user->country_code }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">{{ __('Recovery key') }}</dt>
                    <dd class="text-right text-stone-100">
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
                        <dt class="text-stone-400">{{ __('New recovery key') }}</dt>
                        <dd class="text-right text-stone-100">
                            {{ __('Will be generated at :date', [
                                'date' => $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T'),
                            ]) }}
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                {{ __('Security') }}
            </h2>
            <div class="mt-4 space-y-3 text-sm text-stone-300">
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ public_route('account.profile.edit') }}"
                >
                    {{ __('Edit Profile') }}
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ public_route('account.agreement-preferences') }}"
                >
                    {{ __('Agreement Preferences') }}
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ public_route('account.security') }}"
                >
                    {{ __('Account Security') }}
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ public_route('account.support.index') }}"
                >
                    {{ __('Support Tickets') }}
                </a>
            </div>
        </div>
    </div>

    @include('themes.main.partials.account.game-account-summary')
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
