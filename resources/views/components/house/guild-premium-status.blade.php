@props(['case'])

<p role="status">
    @if ($case->state === 'pending')
        {{ __('Guild house repossession for inactive leader premium is awaiting game confirmation.') }}
    @elseif ($case->state === 'review')
        {{ __('An administrator is reviewing this guild house because the leader did not renew premium before the deadline. Rent remains due.') }}
    @else
        {{ __('The guild leader has no active premium. Renew it before :date UTC to avoid an administrator review.', [
            'date' => gmdate('Y-m-d H:i', $case->protected_until),
        ]) }}
    @endif
</p>
