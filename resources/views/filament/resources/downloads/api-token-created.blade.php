<x-filament-panels::layout.simple>
    <div class="grid gap-4">
        <h1 class="text-xl font-semibold">API token created</h1>
        <p class="text-sm">Copy this token now. It is shown only on this page.</p>
        <div data-api-token-copy class="grid gap-2">
            <x-filament::input.wrapper>
                <x-filament::input readonly aria-label="API token" data-api-token-value
                    :value="$token" class="font-mono" />
                <x-slot name="suffix">
                    <x-filament::icon-button icon="heroicon-o-clipboard-document" label="Copy API token"
                        title="Copy API token" data-api-token-copy-button />
                </x-slot>
            </x-filament::input.wrapper>
            <p data-api-token-copy-status role="status" class="text-sm"></p>
        </div>
        <div>
            <x-filament::button tag="a" :href="$returnUrl">Back to resource</x-filament::button>
        </div>
    </div>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer
        src="{{ asset('js/download-api-token.js') }}"></script>
</x-filament-panels::layout.simple>
