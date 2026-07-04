@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, mixed> $paginator */
    /** @var array<int, string|array<int, string>> $elements */
    /** @var string|false|null $scrollTo */

    if (! isset($scrollTo)) {
        $scrollTo = 'body';
    }

    $previousLabel = 'Previous';
    $nextLabel = 'Next';
    $visibleItemsCount = $paginator->count();

    $scrollIntoViewJsSnippet = ($scrollTo !== false)
        ? <<<JS
           (\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()
        JS
        : '';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="flex flex-col gap-3 border-t border-stone-800 pt-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs uppercase tracking-wide text-stone-500">
            @if ($visibleItemsCount > 0)
                Showing
                <span class="font-semibold text-stone-300">{{ $paginator->firstItem() }}</span>
                to
                <span class="font-semibold text-stone-300">{{ $paginator->lastItem() }}</span>
                of
            @else
                Showing
                <span class="font-semibold text-stone-300">0</span>
                of
            @endif
            <span class="font-semibold text-stone-300">{{ $paginator->total() }}</span>
        </p>

        <div class="flex flex-wrap items-center gap-2">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" aria-label="{{ $previousLabel }}" class="inline-flex h-9 items-center rounded border border-stone-800 px-3 text-sm font-medium text-stone-600">
                    {{ $previousLabel }}
                </span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="inline-flex h-9 items-center rounded border border-stone-700 px-3 text-sm font-medium text-stone-200 transition hover:border-amber-400 hover:text-amber-300 disabled:cursor-wait disabled:opacity-60">
                    {{ $previousLabel }}
                </button>
            @endif

            <div class="hidden items-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="inline-flex h-9 min-w-9 items-center justify-center rounded border border-stone-800 px-2 text-sm text-stone-500">
                            {{ $element }}
                        </span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <span aria-current="page" class="inline-flex h-9 min-w-9 items-center justify-center rounded border border-amber-400 bg-amber-400 px-2 text-sm font-semibold text-stone-950">
                                    {{ $page }}
                                </span>
                            @else
                                <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="inline-flex h-9 min-w-9 items-center justify-center rounded border border-stone-700 px-2 text-sm font-medium text-stone-300 transition hover:border-amber-400 hover:text-amber-300 disabled:cursor-wait disabled:opacity-60" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                    {{ $page }}
                                </button>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="inline-flex h-9 items-center rounded border border-stone-700 px-3 text-sm font-medium text-stone-200 transition hover:border-amber-400 hover:text-amber-300 disabled:cursor-wait disabled:opacity-60">
                    {{ $nextLabel }}
                </button>
            @else
                <span aria-disabled="true" aria-label="{{ $nextLabel }}" class="inline-flex h-9 items-center rounded border border-stone-800 px-3 text-sm font-medium text-stone-600">
                    {{ $nextLabel }}
                </span>
            @endif
        </div>
    </nav>
@endif
