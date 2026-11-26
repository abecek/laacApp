<x-filament-panels::page>
    @foreach ($submissionErrors->getBag('default')->all() as $error)
        <p role="alert" class="text-danger-600">{{ $error }}</p>
    @endforeach

    <x-filament::section heading="Launcher API">
        @php
            $latestJsonUrl = route('downloads.api.latest', ['resourceKey' => $resource->key]);
        @endphp
        <p class="text-sm font-medium">Current release JSON</p>
        <a href="{{ $latestJsonUrl }}" target="_blank" rel="noopener"
            class="break-all font-mono text-sm underline">
            {{ $latestJsonUrl }}
        </a>
        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
            Use this URL to check for the current release. Each version also has its own JSON link,
            which responds when that version is publicly available.
        </p>
        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
            {{ $apiAuthenticationEnabled
                ? 'The JSON endpoints require an Authorization: Bearer header.'
                : 'The JSON endpoints are public.' }}
        </p>
        @if ($apiTokens !== null)
            @include('filament.resources.downloads.api-tokens')
        @endif
    </x-filament::section>

    <x-filament::section heading="Releases" :description="$resource->key">
        @if ($resource->description)
            <p class="text-sm">{{ $resource->description }}</p>
        @endif
        @if ($isEditor && !$canDeleteResource)
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Withdraw published releases before deleting this resource.
                For upcoming releases, cancel their schedules first.
            </p>
        @endif

        @if ($isEditor)
            @php
                $draftErrors = $submissionErrors->getBag('download-draft');
            @endphp
            <form method="post" action="{{ route('admin.downloads.release', $resource->id) }}" class="mt-4 grid gap-3">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    @include('filament.resources.downloads.version-field', [
                        'versionFieldId' => 'download-draft-version',
                        'versionError' => $draftErrors->first('version'),
                        'versionValue' => $draftErrors->any() ? old('version') : null,
                    ])
                </div>
                @foreach (array_merge($draftErrors->get('action'), $draftErrors->get('notes')) as $message)
                    <p role="alert" class="text-sm text-danger-600">{{ $message }}</p>
                @endforeach
                <div>
                    <x-filament::button type="submit" size="sm" color="gray">Create draft</x-filament::button>
                </div>
            </form>
        @endif

        <section aria-labelledby="download-versions-heading" @class(['mt-8' => $isEditor, 'mt-4' => !$isEditor])>
            <h2 id="download-versions-heading" class="mb-3 text-base font-semibold">Versions</h2>
            <div class="space-y-4">
                @forelse ($releases as $release)
                    @php
                        $releaseErrors = $submissionErrors->getBag('download-release-'.$release->id);
                        $publicationErrors = $submissionErrors->getBag('download-publication-'.$release->id);
                    @endphp
                    <x-filament::section :heading="$release->version" collapsible
                        :collapsed="$release->status !== \App\Domain\Downloads\ReleaseStatus::Draft
                            && !$releaseErrors->any() && !$publicationErrors->any()">
                        <x-slot name="description">
                            {{ ucfirst($release->status->value) }}
                            @if ($resource->pinned_release_id === $release->id) · Current (pinned) @endif
                            @if ($release->published_at) · {{ $release->getRawOriginal('published_at') }} UTC @endif
                        </x-slot>
                        @include('filament.resources.downloads.release')
                    </x-filament::section>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">No releases yet.</p>
                @endforelse

                @if ($releases->hasPages())
                    <div>{{ $releases->links() }}</div>
                @endif
            </div>
        </section>
    </x-filament::section>
</x-filament-panels::page>
