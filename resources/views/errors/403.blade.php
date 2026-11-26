@php($reason = $description ?? (isset($exception) ? $exception->getMessage() : ''))

@include('errors.status', [
    'status' => 403,
    'heading' => __('Access denied'),
    'descriptionText' => filled($reason) ? __($reason) : __('You do not have access to this page.'),
])
