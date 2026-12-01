@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Auth\UserRecoveryKeyChangeRequest> $recoveryKeyChangeRequests */
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Auth\UserEmailChangeHistory> $emailChangeHistory */
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Auth\UserLoginEvent> $loginEvents */
    /** @var bool $emailChangeEnabled */
    /** @var bool $publicTwoFactorEnabled */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account Security',
        'title' => 'Security',
        'description' => 'Manage recovery-key status and review recent account activity.',
    ])

    @if (session('status'))
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <livewire:public.account.pending-game-account-activation-form />

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="laac-panel">
            <h2 class="laac-section-label">Recovery Key</h2>
            <div class="mt-4">
                <livewire:public.account.security-recovery-key-form />
            </div>
        </div>

        <div class="laac-panel">
            <h2 class="laac-section-label">Security Actions</h2>
            <div class="mt-4 space-y-3 text-sm">
                <a
                    class="block rounded border border-laac-border p-3 text-laac-body hover:border-laac-accent
                        hover:text-laac-accent"
                    href="{{ public_route('account.password.edit') }}"
                >
                    Change Password
                </a>
                @if ($emailChangeEnabled)
                    <a
                        class="block rounded border border-laac-border p-3 text-laac-body hover:border-laac-accent
                            hover:text-laac-accent"
                        href="{{ public_route('account.email.edit') }}"
                    >
                        Change Email
                    </a>
                @endif
                @if ($publicTwoFactorEnabled)
                    <a
                        class="block rounded border border-laac-border p-3 text-laac-body hover:border-laac-accent
                            hover:text-laac-accent"
                        href="{{ public_route('account.two-factor.setup') }}"
                    >
                        {{ __('Two-Factor Authentication') }}
                    </a>
                @endif
            </div>
        </div>
    </div>

    <div id="recent-login-activity" class="laac-panel scroll-mt-6">
        <h2 class="laac-section-label">Recent Login Activity</h2>

        @if (! $loginHistoryEnabled)
            <p class="mt-4 text-sm text-laac-muted">Login history is disabled by application configuration.</p>
        @elseif ($loginEvents->isEmpty())
            <p class="mt-4 text-sm text-laac-muted">No login activity has been recorded yet.</p>
        @else
            <div class="theme-scrollbar mt-4 overflow-x-auto">
                <table class="laac-table w-full min-w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th class="border-b border-laac-border py-2 pr-4 font-medium">Date</th>
                            <th class="border-b border-laac-border py-2 pr-4 font-medium">IP address</th>
                            <th class="border-b border-laac-border py-2 font-medium">User agent</th>
                        </tr>
                    </thead>
                    <tbody class="text-laac-strong">
                        @foreach ($loginEvents as $event)
                            <tr>
                                <td class="border-b border-laac-border-soft py-2 pr-4">
                                    {{ $event->logged_in_at?->format('Y-m-d H:i:s T') }}
                                </td>
                                <td class="border-b border-laac-border-soft py-2 pr-4">{{ $event->ip_address }}</td>
                                <td class="border-b border-laac-border-soft py-2">
                                    {{ \Illuminate\Support\Str::limit((string) $event->user_agent, 120) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $loginEvents->links(public_theme_view('pagination.simple')) }}
            </div>
        @endif
    </div>

    <div id="recovery-key-change-requests" class="laac-panel scroll-mt-6">
        <h2 class="laac-section-label">Recovery Key Change Requests</h2>

        @if ($recoveryKeyChangeRequests->isEmpty())
            <p class="mt-4 text-sm text-laac-muted">No recovery key change requests have been recorded yet.</p>
        @else
            <div class="theme-scrollbar mt-4 overflow-x-auto">
                <table class="laac-table w-full min-w-full text-left text-sm">
                    <thead>
                    <tr>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Request</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Status</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Requested at</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Activates at</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Activated at</th>
                        <th class="border-b border-laac-border py-2 font-medium">Cancelled at</th>
                    </tr>
                    </thead>
                    <tbody class="text-laac-strong">
                    @foreach ($recoveryKeyChangeRequests as $changeRequest)
                        <tr>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                #{{ $changeRequest->getKey() }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ ucfirst((string) $changeRequest->getRawOriginal('status')) }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $changeRequest->requested_at?->format('Y-m-d H:i:s T') }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $changeRequest->activates_at?->format('Y-m-d H:i:s T') ?? 'None' }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $changeRequest->activated_at?->format('Y-m-d H:i:s T') ?? 'None' }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2">
                                {{ $changeRequest->cancelled_at?->format('Y-m-d H:i:s T') ?? 'None' }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $recoveryKeyChangeRequests->links(public_theme_view('pagination.simple')) }}
            </div>
        @endif
    </div>

    <div id="email-change-history" class="laac-panel scroll-mt-6">
        <h2 class="laac-section-label">Email Change History</h2>

        @if ($emailChangeHistory->isEmpty())
            <p class="mt-4 text-sm text-laac-muted">No email changes have been recorded yet.</p>
        @else
            <div class="theme-scrollbar mt-4 overflow-x-auto">
                <table class="laac-table w-full min-w-full text-left text-sm">
                    <thead>
                    <tr>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Method</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Status</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Previous email</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">New email</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Requested at</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Changed at</th>
                        <th class="border-b border-laac-border py-2 pr-4 font-medium">Reported at</th>
                        <th class="border-b border-laac-border py-2 font-medium">Security report</th>
                    </tr>
                    </thead>
                    <tbody class="text-laac-strong">
                    @foreach ($emailChangeHistory as $emailChange)
                        <tr>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->method->label() }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ ucfirst(str_replace('_', ' ', $emailChange->status)) }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->old_email }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->new_email }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->requested_at->format('Y-m-d H:i:s T') }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->changed_at?->format('Y-m-d H:i:s T') ?? 'None' }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2 pr-4">
                                {{ $emailChange->reported_at?->format('Y-m-d H:i:s T') ?? 'None' }}
                            </td>
                            <td class="border-b border-laac-border-soft py-2">
                                @if ($emailChange->support_ticket_id === null)
                                    None
                                @else
                                    External report #{{ $emailChange->support_ticket_id }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $emailChangeHistory->links(public_theme_view('pagination.simple')) }}
            </div>
        @endif
    </div>

    @include(public_theme_view('partials.content.back-link'), [
        'url' => public_route('account.dashboard'),
    ])
</section>
