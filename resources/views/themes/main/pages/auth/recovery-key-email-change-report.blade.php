@php
    /** @var \App\Models\Auth\UserRecoveryKeyEmailChange $emailChange */
    /** @var string $token */
@endphp

<section class="mx-auto max-w-xl">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Report Email Change',
        'description' => 'Confirm that this recovery-key email change was not requested by you.',
    ])

    <div class="space-y-5 rounded border border-red-900/70 bg-red-950/20 p-5">
        <div class="space-y-2 text-sm text-stone-200">
            <p>
                A LAAC account email was changed with a recovery key.
            </p>
            <p>
                Previous email: <span class="font-semibold text-stone-100">{{ $emailChange->old_email }}</span>
            </p>
            <p>
                New email: <span class="font-semibold text-stone-100">{{ $emailChange->new_email }}</span>
            </p>
            <p>
                Changed at:
                <span class="font-semibold text-stone-100">
                    {{ $emailChange->changed_at?->format('Y-m-d H:i:s T') ?? 'unknown time' }}
                </span>
            </p>
        </div>

        <form
            action="{{ public_route('recovery-key.email-change.report.store', ['emailChange' => $emailChange, 'token' => $token]) }}"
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
