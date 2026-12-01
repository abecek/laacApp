@php
    /** @var \App\Models\Auth\UserEmailChangeRequest $emailChangeRequest */
    /** @var string $token */
    /** @var string|null $errorMessage */
    /** @var bool $isConfirmed */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Confirm Email Change'),
        'description' => __('Review the new mailbox before applying the pending account change.'),
    ])

    @if ($isConfirmed)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __('The account email has been changed and verified.') }}
        </div>
    @elseif ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @else
        <div class="laac-panel text-sm text-laac-body">
            {{ __('Confirm that this mailbox should become the account email.') }}
        </div>

        <form
            method="POST"
            action="{{ public_route('account.email.confirm', ['emailChangeRequest' => $emailChangeRequest, 'token' => $token]) }}"
        >
            @csrf
            <button
                class="laac-button"
                type="submit"
            >
                {{ __('Confirm Email Change') }}
            </button>
        </form>
    @endif
</section>
