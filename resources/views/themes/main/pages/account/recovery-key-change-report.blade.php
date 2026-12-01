@php
    /** @var \App\Models\Auth\UserRecoveryKeyChangeRequest $changeRequest */
    /** @var string $reportRoute */
@endphp

<section class="mx-auto max-w-xl">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account Security',
        'title' => 'Report Recovery Key Change',
        'description' => 'Confirm that this recovery-key change was not requested by you.',
    ])

    <div class="space-y-5 rounded border border-laac-danger-border-muted/70 bg-laac-danger-surface/20 p-5">
        <div class="space-y-2 text-sm text-laac-strong">
            <p>
                A LAAC recovery key change was requested for your account.
            </p>
            <p>
                Status:
                <span class="font-semibold text-laac-text">{{ $changeRequest->getRawOriginal('status') }}</span>
            </p>
            <p>
                Requested at:
                <span class="font-semibold text-laac-text">
                    {{ $changeRequest->requested_at?->format('Y-m-d H:i:s T') ?? 'unknown time' }}
                </span>
            </p>
            <p>
                Scheduled activation at:
                <span class="font-semibold text-laac-text">
                    {{ $changeRequest->activates_at?->format('Y-m-d H:i:s T') ?? 'unknown time' }}
                </span>
            </p>
            @if ($changeRequest->activated_at !== null)
                <p>
                    Activated at:
                    <span class="font-semibold text-laac-text">
                        {{ $changeRequest->activated_at->format('Y-m-d H:i:s T') }}
                    </span>
                </p>
            @endif
        </div>

        <form
            action="{{ $reportRoute }}"
            method="POST"
        >
            @csrf

            <button
                class="rounded border border-laac-destructive-fill bg-laac-destructive-fill px-4 py-2 text-sm font-semibold text-laac-on-destructive
                    transition hover:bg-laac-destructive-hover"
                type="submit"
            >
                This was not me
            </button>
        </form>
    </div>
</section>
