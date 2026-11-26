<div class="space-y-4">
    @foreach ($regions as $key => $name)
        <section class="space-y-2 rounded-lg border border-gray-200 p-4 dark:border-white/10">
            <h3 class="font-semibold">{{ $name }}</h3>
            @php($region = $menus[$key] ?? ['links' => [], 'sections' => []])
            @if ($key === 'right_sidebar')
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('Account') }} · {{ __('Server') }}</p>
            @endif
            @foreach ($region['sections'] as $section)
                <h4 class="text-sm font-medium">{{ $section['label'] }}</h4>
                @include('filament.navigation.preview-links', ['links' => $section['links']])
            @endforeach
            @include('filament.navigation.preview-links', ['links' => $region['links']])
            @if ($region['links'] === [] && $region['sections'] === [] && $key !== 'right_sidebar')
                <p class="text-sm text-gray-600 dark:text-gray-400">No visible links</p>
            @endif
        </section>
    @endforeach
</div>
