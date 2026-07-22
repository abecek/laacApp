@php
    use App\Models\Content\MediaAsset;

    /** @var MediaAsset $record */
    /** @var list<array{key:string,label:string,url:?string,mime_type:string,size_bytes:int,width:int,height:int,disk:string,path:string,checksum_sha256:string}> $representations */
    /** @var list<array{label:string,source:string,url:?string}> $usages */

    $original = $representations[0] ?? null;
@endphp

<div class="space-y-6">
    <x-filament::section
        heading="Full-size preview"
        description="The original stored representation. Open it in a new tab to inspect it at its natural size."
    >
        @if (filled($original['url'] ?? null))
            <a
                href="{{ $original['url'] }}"
                target="_blank"
                rel="noopener noreferrer"
                class="flex min-h-48 items-center justify-center overflow-hidden rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/10 transition hover:ring-primary-500 dark:bg-white/5 dark:ring-white/10"
            >
                <img
                    src="{{ $original['url'] }}"
                    alt="{{ $record->display_name ?: 'Media asset #'.$record->getKey() }}"
                    class="max-h-[32rem] max-w-full object-contain"
                >
            </a>
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">The original file is no longer available.</p>
        @endif
    </x-filament::section>

    <x-filament::section
        heading="Asset details"
        description="Stable identity and current storage metadata for this asset."
    >
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">UUID</dt>
                <dd class="mt-1 break-all font-mono text-sm text-gray-950 dark:text-white">{{ $record->uuid }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Uploaded by</dt>
                <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $record->uploader?->nickname ?? 'System' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Created</dt>
                <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $record->created_at?->format('Y-m-d H:i:s') ?? 'Unknown' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Updated</dt>
                <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $record->updated_at?->format('Y-m-d H:i:s') ?? 'Unknown' }}</dd>
            </div>
        </dl>
    </x-filament::section>

    <x-filament::section
        heading="Representations"
        description="The original and every generated variant currently recorded for this asset."
    >
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($representations as $representation)
                <article class="overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                    @if (filled($representation['url']))
                        <a
                            href="{{ $representation['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex h-44 items-center justify-center border-b border-gray-200 p-3 dark:border-white/10"
                        >
                            <img
                                src="{{ $representation['url'] }}"
                                alt="{{ $representation['label'] }} representation"
                                class="max-h-full max-w-full object-contain"
                                loading="lazy"
                            >
                        </a>
                    @endif

                    <div class="space-y-2 p-4 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-semibold text-gray-950 dark:text-white">{{ $representation['label'] }}</h3>
                            <span class="rounded-md bg-gray-200 px-2 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">
                                {{ $representation['key'] }}
                            </span>
                        </div>
                        <p class="text-gray-600 dark:text-gray-300">
                            {{ $representation['width'] }} × {{ $representation['height'] }} ·
                            {{ number_format($representation['size_bytes'] / 1024, 1) }} KB ·
                            {{ $representation['mime_type'] }}
                        </p>
                        <dl class="space-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <div><dt class="inline font-medium">Disk:</dt> <dd class="inline">{{ $representation['disk'] }}</dd></div>
                            <div><dt class="inline font-medium">Path:</dt> <dd class="inline break-all font-mono">{{ $representation['path'] }}</dd></div>
                            <div><dt class="inline font-medium">SHA-256:</dt> <dd class="inline break-all font-mono">{{ $representation['checksum_sha256'] }}</dd></div>
                        </dl>
                    </div>
                </article>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section
        heading="Usages ({{ count($usages) }})"
        description="Saved content that currently references this asset. Links are shown when you can edit the target resource."
    >
        @if ($usages === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">This asset is not used by saved content.</p>
        @else
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($usages as $usage)
                    @if (filled($usage['url']))
                        <a
                            href="{{ $usage['url'] }}"
                            class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/10 transition hover:ring-primary-500 dark:bg-white/5 dark:ring-white/10"
                        >
                            <span class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $usage['source'] }}</span>
                            <span class="mt-1 block font-semibold text-primary-600 dark:text-primary-400">{{ $usage['label'] }}</span>
                        </a>
                    @else
                        <article class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                            <span class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $usage['source'] }}</span>
                            <span class="mt-1 block font-semibold text-gray-950 dark:text-white">{{ $usage['label'] }}</span>
                        </article>
                    @endif
                @endforeach
            </div>
        @endif
    </x-filament::section>
</div>
