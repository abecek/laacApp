@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, mixed> $paginator */
    /** @var array<int, string|array<int, string>> $elements */

    $previousLabel = __('Previous');
    $nextLabel = __('Next');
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
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="laac-pagination-control">
                    {{ $previousLabel }}
                </a>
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
                                <a href="{{ $url }}" class="laac-pagination-control" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                    {{ $page }}
                                </a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="laac-pagination-control">
                    {{ $nextLabel }}
                </a>
            @else
                <span aria-disabled="true" aria-label="{{ $nextLabel }}" class="laac-pagination-control">
                    {{ $nextLabel }}
                </span>
            @endif
        </div>
    </nav>
@endif
