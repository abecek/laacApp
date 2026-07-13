@php
    /** @var \App\Models\User $user */
    /** @var \App\Models\Auth\UserRecoveryKeyChangeRequest|null $pendingRecoveryKeyChange */

    $hasActiveRecoveryKey = $user->getRawOriginal('recovery_key_hash') !== null
        && $user->getRawOriginal('recovery_key_revoked_at') === null;
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'My Account',
        'description' => 'Public account overview and future account management entry point.',
    ])

    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Identity</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">Nickname</dt>
                    <dd class="text-right text-stone-100">{{ $user->nickname }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">Email</dt>
                    <dd class="text-right text-stone-100">{{ $user->email }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">Status</dt>
                    <dd class="text-right text-stone-100">{{ $user->getRawOriginal('status') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">Country</dt>
                    <dd class="text-right text-stone-100">{{ $user->country_code }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-stone-400">Recovery key</dt>
                    <dd class="text-right text-stone-100">
                        @if ($pendingRecoveryKeyChange !== null)
                            Change pending
                        @else
                            {{ $hasActiveRecoveryKey ? 'Generated' : 'Not generated' }}
                        @endif
                    </dd>
                </div>
                @if ($pendingRecoveryKeyChange !== null)
                    <div class="flex justify-between gap-4">
                        <dt class="text-stone-400">New recovery key</dt>
                        <dd class="text-right text-stone-100">
                            Will be generated at {{ $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T') }}
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Security</h2>
            <div class="mt-4 space-y-3 text-sm text-stone-300">
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ route('account.profile.edit') }}"
                >
                    Edit Profile
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ route('account.password.edit') }}"
                >
                    Change Password
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ route('account.agreement-preferences') }}"
                >
                    Agreement Preferences
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ route('account.security') }}"
                >
                    Account Security
                </a>
                <a
                    class="block rounded border border-stone-700 p-3 hover:border-amber-300 hover:text-amber-300"
                    href="{{ route('account.support.index') }}"
                >
                    Support Tickets
                </a>
            </div>
        </div>
    </div>

    <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
        TFS account link placeholder. Game database synchronization is intentionally not implemented yet.
    </div>
</section>
