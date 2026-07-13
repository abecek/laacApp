@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\Auth\UserLoginEvent> $recentLoginEvents */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Security',
        'description' => 'Manage recovery-key status and review recent account activity.',
    ])

    @if (session('status'))
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Recovery Key</h2>
            <div class="mt-4">
                <livewire:public.account.security-recovery-key-form />
            </div>
        </div>

        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Security Actions</h2>
            <div class="mt-4 space-y-3 text-sm">
                <a
                    class="block rounded border border-stone-700 p-3 text-stone-300 hover:border-amber-300
                        hover:text-amber-300"
                    href="{{ route('account.password.edit') }}"
                >
                    Change Password
                </a>
                <div class="rounded border border-stone-700 p-3 text-stone-400">
                    2FA is not part of this milestone.
                </div>
            </div>
        </div>
    </div>

    <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Recent Login Activity</h2>

        @if (! $loginHistoryEnabled)
            <p class="mt-4 text-sm text-stone-400">Login history is disabled by application configuration.</p>
        @elseif ($recentLoginEvents->isEmpty())
            <p class="mt-4 text-sm text-stone-400">No login activity has been recorded yet.</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-full text-left text-sm">
                    <thead class="text-stone-400">
                        <tr>
                            <th class="border-b border-stone-700 py-2 pr-4 font-medium">Date</th>
                            <th class="border-b border-stone-700 py-2 pr-4 font-medium">IP address</th>
                            <th class="border-b border-stone-700 py-2 font-medium">User agent</th>
                        </tr>
                    </thead>
                    <tbody class="text-stone-200">
                        @foreach ($recentLoginEvents as $event)
                            <tr>
                                <td class="border-b border-stone-800 py-2 pr-4">
                                    {{ $event->logged_in_at?->toDateTimeString() }}
                                </td>
                                <td class="border-b border-stone-800 py-2 pr-4">{{ $event->ip_address }}</td>
                                <td class="border-b border-stone-800 py-2">
                                    {{ \Illuminate\Support\Str::limit((string) $event->user_agent, 120) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @include('themes.main.partials.content.back-link', [
        'url' => route('account.dashboard'),
    ])
</section>
