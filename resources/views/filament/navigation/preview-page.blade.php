<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="navigation-preview-locale" class="mb-2 block text-sm font-medium">Language</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="navigation-preview-locale" wire:model.live="locale">
                    @foreach ($locales as $code => $definition)
                        <option value="{{ $code }}">{{ $definition['name'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
        <div>
            <label for="navigation-preview-audience" class="mb-2 block text-sm font-medium">View as</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="navigation-preview-audience" wire:model.live="audience">
                    <option value="guest">Guest</option>
                    <option value="authenticated">Signed-in player</option>
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </div>

    @include('filament.navigation.preview')
</x-filament-panels::page>
