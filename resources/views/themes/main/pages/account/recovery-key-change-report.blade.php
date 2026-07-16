@php
    /** @var \App\Models\Auth\UserRecoveryKeyChangeRequest $changeRequest */
    /** @var string $reportRoute */
@endphp

<section class="mx-auto max-w-xl">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Report Recovery Key Change',
        'description' => 'Confirm that this recovery-key change was not requested by you.',
    ])

    <div class="space-y-5 rounded border border-red-900/70 bg-red-950/20 p-5">
        <div class="space-y-2 text-sm text-stone-200">
            <p>
                A LAAC recovery key change was requested for your account.
            </p>
            <p>
                Status:
                <span class="font-semibold text-stone-100">{{ $changeRequest->getRawOriginal('status') }}</span>
            </p>
            <p>
                Requested at:
                <span class="font-semibold text-stone-100">
                    {{ $changeRequest->requested_at?->format('Y-m-d H:i:s T') ?? 'unknown time' }}
                </span>
            </p>
            <p>
                Scheduled activation at:
                <span class="font-semibold text-stone-100">
                    {{ $changeRequest->activates_at?->format('Y-m-d H:i:s T') ?? 'unknown time' }}
                </span>
            </p>
            @if ($changeRequest->activated_at !== null)
                <p>
                    Activated at:
                    <span class="font-semibold text-stone-100">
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
                class="rounded border border-red-400 bg-red-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-red-300"
                type="submit"
            >
                This was not me
            </button>
        </form>
    </div>
</section>
