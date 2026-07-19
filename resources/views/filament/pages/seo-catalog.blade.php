<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Current indexable URLs exposed by the sitemap-ready catalog. Drafts, fallback copies, noindex
        translations, and deleted content are intentionally absent.
    </p>

    {{ $this->table }}
</x-filament-panels::page>
