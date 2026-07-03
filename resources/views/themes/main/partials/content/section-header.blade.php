@php
    /** @var string $eyebrow */
    /** @var string $title */
    /** @var string|null $description */
@endphp

<header>
    <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ $eyebrow }}</p>
    <h2 class="mt-3 text-2xl font-bold text-white">{{ $title }}</h2>

    @if (! empty($description))
        <p class="mt-4 leading-7 text-stone-300">{{ $description }}</p>
    @endif
</header>
