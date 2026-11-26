<x-filament-panels::page>
    <x-filament::section :heading="$resource?->name ?? 'New resource'">
        @if ($draft)
            <x-slot name="description">Draft version {{ $draft->version }}</x-slot>
        @endif
        <form method="post" data-download-upload
            action="{{ $draft ? route('admin.downloads.start', $draft->id)
                : route('admin.downloads.start-version', $resource?->id) }}"
            data-append="{{ route('admin.downloads.append', 'UPLOAD_ID') }}"
            data-finish="{{ route('admin.downloads.finish', 'UPLOAD_ID') }}"
            data-return-url="{{ $returnUrl }}"
            data-limit="{{ $limit }}" class="grid gap-4">
            @csrf

            @if (!$resource)
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <label for="upload-resource-key" class="text-sm font-medium">Resource key</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="upload-resource-key" name="key" required maxlength="80"
                                placeholder="game-client-windows" aria-describedby="upload-resource-key-help" />
                        </x-filament::input.wrapper>
                        <p id="upload-resource-key-help" class="text-sm text-gray-500 dark:text-gray-400">
                            Use a–z and 0–9, separated by single hyphens, e.g. game-client-windows.
                            Up to 80 characters. The key is permanent and appears in the download URL.
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <label for="upload-resource-name" class="text-sm font-medium">Name</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="upload-resource-name" name="resource_name" required maxlength="255" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
                <div class="grid gap-2">
                    <label for="upload-resource-description" class="text-sm font-medium">Description</label>
                    <x-filament::input.wrapper class="fi-fo-textarea">
                        <textarea id="upload-resource-description" name="description" rows="3" maxlength="10000"></textarea>
                    </x-filament::input.wrapper>
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                @if (!$draft)
                    @include('filament.resources.downloads.version-field', ['versionFieldId' => 'upload-package-version'])
                @endif
                @include('filament.resources.downloads.package-field', ['packageFieldId' => 'upload-package-file'])
            </div>

            @if (!$draft)
                <div class="grid gap-2">
                    <label for="upload-package-notes" class="text-sm font-medium">Release notes</label>
                    <x-filament::input.wrapper class="fi-fo-textarea">
                        <textarea id="upload-package-notes" name="notes" rows="3" maxlength="4000"></textarea>
                    </x-filament::input.wrapper>
                </div>
            @endif

            <div>
                <x-filament::button type="submit">
                    {{ $draft?->file_key ? 'Replace package' : 'Upload package' }}
                </x-filament::button>
            </div>
            @include('filament.resources.downloads.upload-feedback')
        </form>
    </x-filament::section>
    @include('filament.resources.downloads.upload-script')
</x-filament-panels::page>
