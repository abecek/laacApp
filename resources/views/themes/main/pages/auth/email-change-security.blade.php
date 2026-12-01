@php
    /** @var \App\Models\Auth\UserEmailChangeRequest $emailChangeRequest */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool $isCancelled */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Review Email Change'),
        'description' => __('Cancel a pending request or report a completed unauthorized change.'),
    ])

    @if ($isCancelled)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __('The pending email change was cancelled. Your current account email was not changed.') }}
        </div>
    @elseif ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @else
        <div class="space-y-3 rounded border border-laac-danger-border-muted/70 bg-laac-danger-surface/20 p-5 text-sm text-laac-strong">
            <p>
                {{ __('Request status:') }}
                <span class="font-semibold text-laac-text">{{ __(ucfirst($emailChangeRequest->status->value)) }}</span>
            </p>
            <p>
                {{ __('Previous email:') }} <span class="font-semibold text-laac-text">{{ $emailChangeRequest->old_email }}</span>
            </p>
            <p>
                {{ __('Requested email:') }} <span class="font-semibold text-laac-text">{{ $emailChangeRequest->new_email }}</span>
            </p>

            @if (
                $emailChangeRequest->status === \App\Domain\Account\EmailChangeRequestStatus::Pending
                && now()->lessThan($emailChangeRequest->expires_at)
            )
                <p>{{ __('Submit this action to cancel the request before the new mailbox confirms it.') }}</p>
            @elseif ($emailChangeRequest->status === \App\Domain\Account\EmailChangeRequestStatus::Confirmed)
                <p>{{ __('Submit this action to create an account-security support report.') }}</p>
            @else
                <p>{{ __('This request can no longer be changed through this link.') }}</p>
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
                        class="rounded border border-laac-destructive-fill bg-laac-destructive-fill px-4 py-2 font-semibold text-laac-on-destructive
                            transition hover:bg-laac-destructive-hover"
                        type="submit"
                    >
                        {{ __('This was not me') }}
                    </button>
                </form>
            @endif
        </div>
    @endif
</section>
