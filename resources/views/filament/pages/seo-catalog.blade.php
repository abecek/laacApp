@php
    /** @var list<\App\Application\Content\Data\SeoPageData> $seoPages */
@endphp

<x-filament-panels::page>
    <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="border-b border-gray-200 p-4 dark:border-white/10">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Current indexable URLs exposed by the sitemap-ready catalog. Drafts, fallback copies, noindex
                translations, and deleted content are intentionally absent.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-white/10">
                <thead>
                    <tr class="text-gray-600 dark:text-gray-300">
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Locale</th>
                        <th class="px-4 py-3">SEO title</th>
                        <th class="px-4 py-3">Canonical URL</th>
                        <th class="px-4 py-3">Last modified</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse ($seoPages as $seoPage)
                        <tr>
                            <td class="px-4 py-3">{{ $seoPage->source }} #{{ $seoPage->sourceId }}</td>
                            <td class="px-4 py-3 uppercase">{{ $seoPage->locale }}</td>
                            <td class="px-4 py-3">{{ $seoPage->seoTitle }}</td>
                            <td class="px-4 py-3">
                                <a class="text-primary-600 hover:underline" href="{{ $seoPage->canonicalUrl }}" target="_blank" rel="noopener noreferrer">
                                    {{ $seoPage->canonicalUrl }}
                                </a>
                            </td>
                            <td class="px-4 py-3">{{ $seoPage->lastModifiedAt->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="px-4 py-6 text-gray-500" colspan="5">No indexable SEO pages are currently available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
