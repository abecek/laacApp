@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, mixed> $paginator */
    /** @var array<int, string|array<int, string>> $elements */
    /** @var string|false|null $scrollTo */

    if (! isset($scrollTo)) {
        $scrollTo = 'body';
    }

    $previousLabel = __('Previous');
    $nextLabel = __('Next');

    $scrollIntoViewJsSnippet = ($scrollTo !== false)
        ? <<<JS
           (\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()
        JS
        : '';
@endphp

@if ($paginator->hasPages())
    <nav
        role="navigation"
        aria-label="{{ __('Pagination navigation') }}"
        class="flex flex-col gap-3 border-t border-laac-border-soft pt-4 sm:flex-row sm:items-center sm:justify-between"
    >
        @include(public_theme_view('pagination.summary'))

        <div class="flex flex-wrap items-center gap-2">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" aria-label="{{ $previousLabel }}" class="laac-pagination-control">
                    {{ $previousLabel }}
                </span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" wire:target="previousPage,nextPage,gotoPage" class="laac-pagination-control disabled:cursor-wait">
                    {{ $previousLabel }}
                </button>
            @endif

            <div class="hidden items-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="laac-pagination-control">
                            {{ $element }}
                        </span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <span aria-current="page" class="laac-pagination-control">
                                    {{ $page }}
                                </span>
                            @else
                                <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" wire:target="previousPage,nextPage,gotoPage" class="laac-pagination-control disabled:cursor-wait" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                    {{ $page }}
                                </button>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" wire:target="previousPage,nextPage,gotoPage" class="laac-pagination-control disabled:cursor-wait">
                    {{ $nextLabel }}
                </button>
            @else
                <span aria-disabled="true" aria-label="{{ $nextLabel }}" class="laac-pagination-control">
                    {{ $nextLabel }}
                </span>
            @endif
        </div>
    </nav>
@endif
