<section aria-label="{{ __('Downloads') }}" class="laac-table-frame @container min-w-0 overflow-hidden">
    @if ($items === [])
        <p class="bg-laac-surface/50 px-4 py-5 text-sm text-laac-body">{{ __('No downloads are available yet.') }}</p>
    @else
        <table role="table" class="laac-table laac-table--stacked block w-full text-left @min-[27rem]:table">
            <thead role="rowgroup" class="sr-only text-xs @min-[27rem]:not-sr-only @min-[27rem]:table-header-group">
                <tr role="row">
                    <th role="columnheader" scope="col" class="px-4 py-2.5">{{ __('Package') }}</th>
                    <th role="columnheader" scope="col" class="px-4 py-2.5">{{ __('Release details') }}</th>
                    <th role="columnheader" scope="col" class="px-4 py-2.5"><span class="sr-only">{{ __('Download') }}</span></th>
                </tr>
            </thead>
            <tbody role="rowgroup" class="block divide-y divide-laac-border @min-[27rem]:table-row-group">
                @foreach ($items as $item)
                    @php
                        $resource = $item['resource'];
                        $release = $item['release'];
                        $published = $release->published_at;
                        $fileSize = Illuminate\Support\Number::fileSize($release->size_bytes ?? 0, maxPrecision: 1);
                    @endphp
                    <tr role="row" class="grid gap-3 p-4 @min-[27rem]:table-row @min-[27rem]:p-0">
                        <th role="rowheader" scope="row" class="min-w-0 text-left align-middle @min-[27rem]:w-1/2 @min-[27rem]:px-4 @min-[27rem]:py-4">
                            <span class="block wrap-anywhere text-base font-semibold text-laac-text">{{ $resource->name }}</span>
                            @if ($resource->description)
                                <p class="mt-1 whitespace-pre-line wrap-anywhere text-sm font-normal leading-5 text-laac-muted">{{ $resource->description }}</p>
                            @endif
                            @if ($release->notes)
                                <details class="mt-1 text-xs font-normal text-laac-muted">
                                    <summary class="w-fit text-laac-body hover:text-laac-text">{{ __('Release notes') }}</summary>
                                    <p class="mt-1 whitespace-pre-line wrap-anywhere leading-5">{{ $release->notes }}</p>
                                </details>
                            @endif
                        </th>
                        <td role="cell" class="min-w-0 align-middle text-xs text-laac-muted @min-[27rem]:px-4 @min-[27rem]:py-4">
                            <div class="flex flex-wrap items-baseline gap-x-2.5 gap-y-1 tabular-nums">
                                <span class="laac-badge wrap-anywhere">
                                    <span class="sr-only">{{ __('Version') }} </span>{{ $release->version }}
                                </span>
                                <span><span class="sr-only">{{ __('File size') }} </span>{{ $fileSize }}</span>
                                @if ($published)
                                    <time datetime="{{ $published->toAtomString() }}" class="whitespace-nowrap">
                                        <span class="sr-only">{{ __('Published') }} </span>{{ $published->toDateString() }}
                                    </time>
                                @endif
                            </div>
                            <span class="mt-1 block wrap-anywhere font-mono">{{ $release->file_name }}</span>
                        </td>
                        <td role="cell" class="align-middle @min-[27rem]:px-4 @min-[27rem]:py-4 @min-[27rem]:text-right">
                            @if ($item['ready'])
                                <a
                                    class="laac-button laac-button--compact gap-2 whitespace-nowrap"
                                    href="{{ route('downloads.file', ['resourceKey' => $resource->key, 'version' => $release->version]) }}"
                                    aria-label="{{ __('Download :package', ['package' => $resource->name]) }}"
                                >
                                    <x-heroicon-o-arrow-down-tray class="size-4 shrink-0" aria-hidden="true" />
                                    {{ __('Download') }}
                                </a>
                            @else
                                <span class="text-xs text-laac-muted">{{ __('This download is temporarily unavailable.') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
