@php
    $fieldPrefix = 'download-release-'.$release->id;
    $draft = $release->status === \App\Domain\Downloads\ReleaseStatus::Draft;
    $public = in_array($release->status->value, ['published', 'scheduled'], true)
        && $release->getRawOriginal('published_at') <= $now;
    $submittedNotes = old('notes');
    $submittedDate = old('date');
@endphp

@if ($isEditor)
    <form method="post" action="{{ route('admin.downloads.release', [$resource->id, $release->id]) }}"
        class="grid gap-4">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            @include('filament.resources.downloads.version-field', [
                'versionFieldId' => $fieldPrefix.'-version',
                'versionValue' => $draft && $releaseErrors->any() ? old('version') : $release->version,
                'versionError' => $releaseErrors->first('version'),
                'versionReadOnly' => !$draft,
            ])
        </div>
        <div class="grid gap-2">
            <label for="{{ $fieldPrefix }}-notes" class="text-sm font-medium">Release notes</label>
            <x-filament::input.wrapper class="fi-fo-textarea" :valid="!$releaseErrors->has('notes')">
                <textarea id="{{ $fieldPrefix }}-notes" name="notes" rows="4" maxlength="4000"
                    aria-invalid="{{ $releaseErrors->has('notes') ? 'true' : 'false' }}"
                    @if ($releaseErrors->has('notes')) aria-describedby="{{ $fieldPrefix }}-notes-error" @endif
                >{{ $releaseErrors->any() && is_string($submittedNotes) ? $submittedNotes : $release->notes }}</textarea>
            </x-filament::input.wrapper>
            @if ($releaseErrors->has('notes'))
                <p id="{{ $fieldPrefix }}-notes-error" role="alert" class="text-sm text-danger-600">
                    {{ $releaseErrors->first('notes') }}
                </p>
            @endif
        </div>
        @foreach ($releaseErrors->get('action') as $message)
            <p role="alert" class="text-sm text-danger-600">{{ $message }}</p>
        @endforeach
        <div>
            <x-filament::button type="submit" size="sm">Save release</x-filament::button>
        </div>
    </form>
@endif

@if ($release->file_key)
    <p class="mt-4 break-all">
        {{ $release->file_name }} · {{ number_format($release->size_bytes) }} bytes · SHA-256 {{ $release->sha256 }}
    </p>
@endif

<div class="mt-3 flex flex-wrap gap-2">
    @if ($release->file_key)
        <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-m-arrow-down-tray"
            :href="route('admin.downloads.preview', $release->id)">
            Download private preview
        </x-filament::button>
    @endif
    @if ($draft && $isUploader)
        <x-filament::button tag="a" size="sm"
            :href="\App\Filament\Resources\DownloadResources\DownloadResourceResource::getUrl(
                'upload',
                ['resource' => $resource->id, 'release' => $release->id],
            )">
            {{ $release->file_key ? 'Replace package' : 'Upload package' }}
        </x-filament::button>
    @endif
    <x-filament::button tag="a" size="sm" color="gray" target="_blank" rel="noopener"
        :href="route('downloads.api.version', ['resourceKey' => $resource->key, 'version' => $release->version])">
        Version JSON
    </x-filament::button>
    @if ($draft && $isEditor)
        <x-filament::button type="button" size="sm" color="danger"
            wire:click="mountAction('deleteDraft', { releaseId: '{{ $release->id }}' })">
            Delete draft
        </x-filament::button>
    @endif
</div>

@if ($isPublisher)
    <form method="post" action="{{ route('admin.downloads.publication', $release->id) }}" class="mt-4 grid gap-3">
        @csrf
        @if ($draft && $release->file_key)
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <label for="{{ $fieldPrefix }}-date" class="text-sm font-medium">Publication time (UTC)</label>
                    <x-filament::input.wrapper :valid="!$publicationErrors->has('date')">
                        <x-filament::input id="{{ $fieldPrefix }}-date" type="datetime-local" name="date"
                            :value="$publicationErrors->any() && is_string($submittedDate) ? $submittedDate : null"
                            aria-invalid="{{ $publicationErrors->has('date') ? 'true' : 'false' }}"
                            :aria-describedby="$publicationErrors->has('date') ? $fieldPrefix.'-date-error' : null" />
                    </x-filament::input.wrapper>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-filament::button name="action" value="publish" type="submit" size="sm">Publish now</x-filament::button>
                <x-filament::button name="action" value="schedule" type="submit" size="sm" color="gray">
                    Schedule
                </x-filament::button>
            </div>
        @elseif ($public)
            @if ($resource->pinned_release_id === $release->id)
                <label class="flex items-center gap-2 text-sm">
                    <x-filament::input.checkbox name="confirm_auto" value="1" />
                    Withdrawing this pinned version returns current selection to automatic.
                </label>
            @endif
            <div class="flex flex-wrap gap-2">
                @if ($resource->pinned_release_id === $release->id)
                    <x-filament::button name="action" value="unpin" type="submit" size="sm">
                        Use automatic current
                    </x-filament::button>
                @else
                    <x-filament::button name="action" value="pin" type="submit" size="sm">Pin as current</x-filament::button>
                @endif
                <x-filament::button name="action" :value="$release->always_available ? 'inherit' : 'always'"
                    type="submit" size="sm">
                    {{ $release->always_available ? 'Use configured availability' : 'Keep this version available' }}
                </x-filament::button>
                <x-filament::button name="action" value="withdraw" type="submit" size="sm" color="danger">
                    Withdraw
                </x-filament::button>
            </div>
        @elseif ($release->status === \App\Domain\Downloads\ReleaseStatus::Withdrawn)
            <div class="space-y-2">
                <x-filament::button name="action" value="restore" type="submit" size="sm">
                    Restore release
                </x-filament::button>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Restored releases use their original publication date and the current availability settings.
                </p>
            </div>
        @elseif ($release->status->value === 'scheduled')
            <div>
                <x-filament::button name="action" value="cancel" type="submit" size="sm">Cancel schedule</x-filament::button>
            </div>
        @endif
        @foreach ($publicationErrors->get('action') as $message)
            <p role="alert" class="text-sm text-danger-600">{{ $message }}</p>
        @endforeach
        @foreach ($publicationErrors->get('date') as $message)
            <p id="{{ $fieldPrefix }}-date-error" role="alert" class="text-sm text-danger-600">{{ $message }}</p>
        @endforeach
    </form>
@endif
