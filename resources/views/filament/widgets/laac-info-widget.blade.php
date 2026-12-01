<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-950 dark:text-white">LAAC</h2>
                <p class="mt-1 wrap-anywhere text-sm text-gray-600 dark:text-gray-400">
                    {{ app(\App\Infrastructure\Release\LaacVersion::class)->current() }}
                </p>
            </div>

            <x-filament::link
                color="gray"
                href="https://github.com/abecek/laacApp/"
                :icon="\Filament\Support\Icons\Heroicon::CodeBracket"
                rel="noopener noreferrer"
                target="_blank"
            >
                GitHub
            </x-filament::link>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
