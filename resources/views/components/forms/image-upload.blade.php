@props(['policy', 'preview' => null])

<div class="space-y-3">
    <label class="block space-y-2 text-sm text-laac-strong">
        <span>{{ __('Choose image') }}</span>
        <input type="file" accept="{{ implode(',', $policy->mimeTypes) }}" {{ $attributes }}
            class="block min-h-11 w-full min-w-0 rounded border border-laac-border-strong bg-laac-canvas p-2
                file:mr-3 file:rounded file:border-0 file:bg-laac-raised file:px-3 file:py-2 file:text-laac-accent-text">
    </label>
    <p class="text-sm leading-6 text-laac-muted">
        {{ __('Allowed formats') }}: {{ implode(', ', array_map(
            fn ($mime) => strtoupper(substr($mime, 6)), $policy->mimeTypes
        )) }}.<br>
        {{ __('Maximum file size') }}: {{ intdiv($policy->maxBytes, 1024) }} KB.<br>
        {{ $policy->minWidth === $policy->maxWidth && $policy->minHeight === $policy->maxHeight
            ? __('Required dimensions') : __('Maximum dimensions') }}:
        {{ $policy->maxWidth }} × {{ $policy->maxHeight }} px.
    </p>
    @if ($preview)
        <img src="{{ $preview }}" alt="{{ __('New image preview') }}"
            class="max-h-40 max-w-full rounded-lg border border-laac-border object-contain">
    @endif
</div>
