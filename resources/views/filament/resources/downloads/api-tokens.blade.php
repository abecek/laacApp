<div class="mt-4 space-y-4">
    <h2 class="text-base font-semibold">API tokens</h2>
    @foreach ($submissionErrors->getBag('download-api-token')->all() as $error)
        <p role="alert" class="text-sm text-danger-600">{{ $error }}</p>
    @endforeach
    <form method="post" action="{{ route('admin.downloads.api-tokens.store', $resource->id) }}" class="grid gap-2">
        @csrf
        <label for="download-api-token-name" class="text-sm font-medium">Token name</label>
        <x-filament::input.wrapper>
            <x-filament::input id="download-api-token-name" name="name" :value="old('name')" maxlength="80" required />
        </x-filament::input.wrapper>
        <div>
            <x-filament::button type="submit" size="sm">Generate token</x-filament::button>
        </div>
    </form>
    @forelse ($apiTokens as $apiToken)
        <form method="post" action="{{ route('admin.downloads.api-tokens.destroy', [$resource->id, $apiToken->id]) }}"
            class="flex flex-wrap items-center justify-between gap-2">
            @csrf
            @method('DELETE')
            <div class="break-all text-sm">
                <p class="font-medium">{{ $apiToken->name }}</p>
                <time datetime="{{ $apiToken->created_at?->toAtomString() }}" class="text-gray-500 dark:text-gray-400">
                    {{ $apiToken->created_at?->format('Y-m-d H:i') }} UTC
                </time>
            </div>
            <x-filament::button type="submit" size="sm" color="gray">Revoke token</x-filament::button>
        </form>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">No API tokens yet.</p>
    @endforelse
</div>
