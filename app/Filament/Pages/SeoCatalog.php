<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageCatalog as SeoPageCatalogReader;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Pages\Page;
use Filament\Support\ArrayRecord;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class SeoCatalog extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.seo-catalog';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'SEO Catalog';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ContentSeoView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (
                ?string $search,
                ?array $filters,
                int|string $page,
                int|string $recordsPerPage,
                ?string $sortColumn,
                ?string $sortDirection,
            ): LengthAwarePaginator => $this->records(
                $search,
                $filters,
                (int) $page,
                (int) $recordsPerPage,
                $sortColumn,
                $sortDirection,
            ))
            ->columns([
                TextColumn::make('source')->badge()->searchable()->sortable(),
                TextColumn::make('source_id')->label('Source ID')->searchable()->sortable(),
                TextColumn::make('locale')->badge()->searchable()->sortable(),
                TextColumn::make('seo_title')->label('SEO title')->searchable()->sortable()->wrap(),
                TextColumn::make('canonical_url')
                    ->label('Canonical URL')
                    ->searchable()
                    ->url(fn (string $state): string => $state, shouldOpenInNewTab: true)
                    ->wrap(),
                TextColumn::make('last_modified_at')->label('Last modified')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')->options([
                    'system' => 'System pages',
                    'manual' => 'Manual paths',
                    'content' => 'CMS content',
                ]),
                SelectFilter::make('locale')->options($this->localeOptions()),
            ])
            ->defaultSort('last_modified_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('No indexable SEO pages')
            ->emptyStateDescription('Drafts, fallback copies, noindex translations, and deleted content are excluded.');
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function records(
        ?string $search,
        ?array $filters,
        int $page,
        int $recordsPerPage,
        ?string $sortColumn,
        ?string $sortDirection,
    ): LengthAwarePaginator {
        $records = collect(app(SeoPageCatalogReader::class)->indexablePages())
            ->map(fn (SeoPageData $page): array => $this->mapPage($page));

        $records = $this->filterRecords($records, $search, $filters);
        $records = $this->sortRecords($records, $sortColumn, $sortDirection);

        return new LengthAwarePaginator(
            $records->forPage($page, $recordsPerPage)->values(),
            $records->count(),
            $recordsPerPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => $this->getTablePaginationPageName(),
            ],
        );
    }

    /** @return array<string, mixed> */
    private function mapPage(SeoPageData $page): array
    {
        return [
            ArrayRecord::getKeyName() => implode(':', [$page->source, $page->sourceId, $page->locale]),
            'source' => $page->source,
            'source_id' => $page->sourceId,
            'locale' => $page->locale,
            'seo_title' => $page->seoTitle,
            'canonical_url' => $page->canonicalUrl,
            'last_modified_at' => $page->lastModifiedAt,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $records
     * @param  array<string, mixed>|null  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function filterRecords(Collection $records, ?string $search, ?array $filters): Collection
    {
        $source = data_get($filters, 'source.value');
        $locale = data_get($filters, 'locale.value');

        return $records
            ->when(filled($source), fn (Collection $items): Collection => $items
                ->where('source', $source))
            ->when(filled($locale), fn (Collection $items): Collection => $items
                ->where('locale', $locale))
            ->when(filled($search), function (Collection $items) use ($search): Collection {
                $needle = mb_strtolower((string) $search);

                return $items->filter(function (array $record) use ($needle): bool {
                    $haystack = implode(' ', [
                        $record['source'],
                        $record['source_id'],
                        $record['locale'],
                        $record['seo_title'],
                        $record['canonical_url'],
                    ]);

                    return str_contains(mb_strtolower($haystack), $needle);
                });
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $records
     * @return Collection<int, array<string, mixed>>
     */
    private function sortRecords(Collection $records, ?string $column, ?string $direction): Collection
    {
        $sortableColumns = ['source', 'source_id', 'locale', 'seo_title', 'last_modified_at'];
        $column = in_array($column, $sortableColumns, true) ? $column : 'last_modified_at';

        return $records
            ->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, $direction !== 'asc')
            ->values();
    }

    /** @return array<string, string> */
    private function localeOptions(): array
    {
        return collect(app(PublicLocaleRegistry::class)->all())
            ->mapWithKeys(fn (array $definition, string $locale): array => [
                $locale => $definition['name'],
            ])
            ->all();
    }
}
