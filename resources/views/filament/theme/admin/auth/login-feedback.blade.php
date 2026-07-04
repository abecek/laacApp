@php
    /** @var array{status: 'danger'|'success', message: string}|null $activationFeedback */

    $isDanger = $activationFeedback['status'] === 'danger';
@endphp

<div
    @class([
        'laac-admin-login-feedback',
        'laac-admin-login-feedback-danger' => $isDanger,
        'laac-admin-login-feedback-success' => ! $isDanger,
    ])
    role="{{ $isDanger ? 'alert' : 'status' }}"
>
    <p class="laac-admin-login-feedback-message">
        {{ $activationFeedback['message'] }}
    </p>
</div>
