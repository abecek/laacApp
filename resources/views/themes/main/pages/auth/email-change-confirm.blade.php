@php
    /** @var \App\Models\Auth\UserEmailChangeRequest $emailChangeRequest */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool $isConfirmed */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Confirm Email Change',
        'description' => 'Review the new mailbox before applying the pending account change.',
    ])

    @if ($isConfirmed)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            The account email has been changed and verified.
        </div>
    @elseif ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @else
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm text-stone-300">
            Confirm that this mailbox should become the account email.
        </div>

        <form
            method="POST"
            action="{{ public_route('account.email.confirm', ['emailChangeRequest' => $emailChangeRequest, 'token' => $token]) }}"
        >
            @csrf
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300"
                type="submit"
            >
                Confirm Email Change
            </button>
        </form>
    @endif
</section>
