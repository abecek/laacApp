<section aria-label="{{ __('Downloads') }}" class="@container min-w-0 overflow-hidden rounded-lg border border-stone-700">
    @if ($items === [])
        <p class="bg-stone-900/50 px-4 py-5 text-sm text-stone-300">{{ __('No downloads are available yet.') }}</p>
    @else
        <table role="table" class="block w-full text-left @min-[27rem]:table">
            <thead role="rowgroup" class="sr-only bg-stone-800 text-xs font-semibold text-stone-300 @min-[27rem]:not-sr-only @min-[27rem]:table-header-group">
                <tr role="row">
                    <th role="columnheader" scope="col" class="px-4 py-2.5">{{ __('Package') }}</th>
                    <th role="columnheader" scope="col" class="px-4 py-2.5">{{ __('Release details') }}</th>
                    <th role="columnheader" scope="col" class="px-4 py-2.5"><span class="sr-only">{{ __('Download') }}</span></th>
                </tr>
            </thead>
            <tbody role="rowgroup" class="block divide-y divide-stone-700 @min-[27rem]:table-row-group">
                @foreach ($items as $item)
                    @php
                        $resource = $item['resource'];
                        $release = $item['release'];
                        $published = $release->published_at;
                        $fileSize = Illuminate\Support\Number::fileSize($release->size_bytes ?? 0, maxPrecision: 1);
                    @endphp
                    <tr role="row" class="grid gap-3 p-4 @min-[27rem]:table-row @min-[27rem]:p-0">
                        <th role="rowheader" scope="row" class="min-w-0 text-left align-middle @min-[27rem]:w-1/2 @min-[27rem]:px-4 @min-[27rem]:py-4">
                            <span class="block wrap-anywhere text-base font-semibold text-stone-100">{{ $resource->name }}</span>
                            @if ($resource->description)
                                <p class="mt-1 whitespace-pre-line wrap-anywhere text-sm font-normal leading-5 text-stone-400">{{ $resource->description }}</p>
                            @endif
                            @if ($release->notes)
                                <details class="mt-1 text-xs font-normal text-stone-400">
                                    <summary class="w-fit text-stone-300 hover:text-stone-100">{{ __('Release notes') }}</summary>
                                    <p class="mt-1 whitespace-pre-line wrap-anywhere leading-5">{{ $release->notes }}</p>
                                </details>
                            @endif
                        </th>
                        <td role="cell" class="min-w-0 align-middle text-xs text-stone-400 @min-[27rem]:px-4 @min-[27rem]:py-4">
                            <div class="flex flex-wrap items-baseline gap-x-2.5 gap-y-1 tabular-nums">
                                <span class="wrap-anywhere rounded bg-stone-800 px-1.5 py-0.5 font-medium text-stone-200">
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
                                    class="inline-flex min-h-10 items-center gap-2 whitespace-nowrap rounded-md border border-amber-500/60 bg-amber-400/10 px-3 text-sm font-semibold text-amber-200 transition-colors hover:border-amber-300 hover:bg-amber-300 hover:text-stone-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-300"
                                    href="{{ route('downloads.file', ['resourceKey' => $resource->key, 'version' => $release->version]) }}"
                                    aria-label="{{ __('Download :package', ['package' => $resource->name]) }}"
                                >
                                    <x-heroicon-o-arrow-down-tray class="size-4 shrink-0" aria-hidden="true" />
                                    {{ __('Download') }}
                                </a>
                            @else
                                <span class="text-xs text-stone-400">{{ __('This download is temporarily unavailable.') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
