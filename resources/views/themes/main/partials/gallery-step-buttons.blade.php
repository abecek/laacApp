@foreach ([-1 => __('Previous photo'), 1 => __('Next photo')] as $step => $label)
    <button type="button" data-gallery-step="{{ $step }}" aria-label="{{ $label }}" hidden
        @class([
            'absolute top-1/2 grid size-11 -translate-y-1/2 cursor-pointer place-items-center rounded-full',
            'border border-laac-media-control-border bg-laac-canvas/85 text-laac-text shadow-sm hover:border-laac-accent hover:text-laac-accent',
            'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-laac-accent',
            'left-1' => $step === -1,
            'right-1' => $step === 1,
        ])>
        <x-heroicon-o-chevron-right class="size-5 opacity-50 {{ $step === -1 ? 'rotate-180' : '' }}"
            aria-hidden="true" />
    </button>
@endforeach
