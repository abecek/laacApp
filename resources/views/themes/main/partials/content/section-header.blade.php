@php
    /** @var string|null $eyebrow */
    /** @var string $title */
    /** @var string|null $description */
    $eyebrow = isset($sidebarSectionLabel) ? null : ($eyebrow ?? null);
@endphp

<header>
    @if (! empty($eyebrow))
        <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ $eyebrow }}</p>
    @endif
    <h2 @class(['text-2xl font-bold text-white', 'mt-3' => ! empty($eyebrow)])>{{ $title }}</h2>

    @if (! empty($description))
        <p class="mt-4 leading-7 text-stone-300">{{ $description }}</p>
    @endif
</header>
