@props(['href', 'variant' => 'primary', 'size' => 'standard'])

<a href="{{ $href }}" data-variant="{{ $variant }}" data-size="{{ $size }}"
    {{ $attributes->class(['laac-button']) }}>{{ $slot }}</a>
