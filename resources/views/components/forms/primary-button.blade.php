@props(['type' => 'submit', 'variant' => 'primary', 'size' => 'standard'])

<button type="{{ $type }}" data-variant="{{ $variant }}" data-size="{{ $size }}"
    {{ $attributes->class(['laac-button']) }}>{{ $slot }}</button>
