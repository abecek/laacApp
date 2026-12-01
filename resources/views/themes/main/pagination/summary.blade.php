<p class="text-xs uppercase tracking-wide text-laac-muted">
    @if ($paginator->firstItem() !== null)
        {{ __('Showing :first to :last of :total', [
            'first' => $paginator->firstItem(),
            'last' => $paginator->lastItem(),
            'total' => $paginator->total(),
        ]) }}
    @else
        {{ __('Showing 0 of :total', ['total' => $paginator->total()]) }}
    @endif
</p>
