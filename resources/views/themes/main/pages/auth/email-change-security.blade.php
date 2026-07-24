@php
    /** @var \App\Models\Auth\UserEmailChangeRequest $emailChangeRequest */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool $isCancelled */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Review Email Change',
        'description' => 'Cancel a pending request or report a completed unauthorized change.',
    ])

    @if ($isCancelled)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            The pending email change was cancelled. Your current account email was not changed.
        </div>
    @elseif ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @else
        <div class="space-y-3 rounded border border-red-900/70 bg-red-950/20 p-5 text-sm text-stone-200">
            <p>
                Request status:
                <span class="font-semibold text-stone-100">{{ ucfirst($emailChangeRequest->status->value) }}</span>
            </p>
            <p>
                Previous email: <span class="font-semibold text-stone-100">{{ $emailChangeRequest->old_email }}</span>
            </p>
            <p>
                Requested email: <span class="font-semibold text-stone-100">{{ $emailChangeRequest->new_email }}</span>
            </p>

            @if (
                $emailChangeRequest->status === \App\Domain\Account\EmailChangeRequestStatus::Pending
                && now()->lessThan($emailChangeRequest->expires_at)
            )
                <p>Submit this action to cancel the request before the new mailbox confirms it.</p>
            @elseif ($emailChangeRequest->status === \App\Domain\Account\EmailChangeRequestStatus::Confirmed)
                <p>Submit this action to create an account-security support report.</p>
            @else
                <p>This request can no longer be changed through this link.</p>
            @endif

            @if (in_array($emailChangeRequest->status, [
                \App\Domain\Account\EmailChangeRequestStatus::Confirmed,
            ], true) || (
                $emailChangeRequest->status === \App\Domain\Account\EmailChangeRequestStatus::Pending
                && now()->lessThan($emailChangeRequest->expires_at)
            ))
                <form
                    method="POST"
                    action="{{ public_route('account.email.security.store', ['emailChangeRequest' => $emailChangeRequest, 'token' => $token]) }}"
                >
                    @csrf
                    <button
                        class="rounded border border-red-400 bg-red-400 px-4 py-2 font-semibold text-stone-950
                            transition hover:bg-red-300"
                        type="submit"
                    >
                        This was not me
                    </button>
                </form>
            @endif
        </div>
    @endif
</section>
