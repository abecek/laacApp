@props(['categoryLabel', 'statusLabel'])

<div {{ $attributes->class(['flex flex-wrap items-center gap-2 uppercase tracking-wide']) }}>
    <span class="laac-badge rounded-full border-laac-border bg-laac-surface/80 px-3 py-1">{{ $categoryLabel }}</span>
    <span aria-hidden="true" class="text-sm text-laac-dim">•</span>
    <span class="laac-badge rounded-full border-laac-accent-border-muted/80 bg-laac-accent-surface/40 px-3 py-1
        text-laac-accent-text">{{ $statusLabel }}</span>
</div>
