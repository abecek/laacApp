# Content Application

This context contains localized public news/changelog read use cases, DTOs, reader contracts, and bounded public
pagination configuration. Public DTOs expose the requested/resolved locale, fallback state, real translation slugs,
SEO metadata, indexability, and translation update time without leaking Eloquent models.

`SeoPageCatalog` aggregates system-route and CMS-content providers into the read contract shared by the SEO admin
inventory and sitemap generator. It exposes only canonical, indexable, actually translated URLs; a displayed
fallback does not create a synthetic sitemap locale. `ContentEntryEditor`, `ContentCategoryEditor`, and
`SystemSeoPageEditor` and `ManualSeoPageEditor` own permission checks, validation, transactions, sanitization, and safe
audit events for the
Filament write side. `SystemSeoMetadataReaderInterface` keeps public layout metadata independent of Eloquent.
Rich HTML rendering keeps editor formatting explicit and safe, publication errors remain field-level validation
feedback, and the admin SEO catalog exposes the same indexable provider output through a native Filament table. The
Filament source editor validates tags through the same explicit HTML policy that configures application-level
sanitization, then modifies the existing RichEditor state without bypassing save-time defense in depth.
The Media Library stores immutable asset UUIDs in HTML and keeps disk/path metadata replaceable per asset and variant.
HTML normalization resolves delivery URLs through Laravel Filesystem and still accepts legacy managed-path references.
`MediaAssetUsageCatalog` aggregates domain-specific usage sources, so future editorial consumers can participate in
deletion protection without changing library code. Cleanup purges retired unused assets after the grace period and
continues scanning aged unreferenced legacy files. The configured batch size bounds deletions, while usage and storage
scans still cover the complete managed content set. Milestone 9.4.1 reuses the same catalog for admin inspection and
blocked-delete feedback. Filament-specific destination URLs are resolved by its presentation adapter rather than being
added to `MediaAssetUsageData`, preserving the application contract for future non-Filament consumers.

Milestone 9.4.2 adds `MediaAlbumEditor` as the authorization, validation, transaction, and audit boundary for internal
album lifecycle and asset membership changes. Albums remain storage- and usage-neutral many-to-many organization.
Upload may attach existing albums under upload permission, while later synchronization and bulk add/remove require
media update permission. Bulk audit records retain only their album target and affected count.
The album edit UI is a nested Livewire adapter with paginated attached/available thumbnail grids; it delegates every
membership mutation to `MediaAlbumEditor` and exposes read-only membership tiles to view-only administrators.

Milestone 9.4.3 adds `MediaAssetPickerCatalog` as the reusable read boundary for visual asset selection. It performs
debounced search, album/Unfiled filtering, and fixed-size server pagination without copying the catalog into the rich
editor's Livewire payload. The picker receives thumbnail URLs only, keeps the selected UUID independent from the
current result page, and leaves per-use alternative text outside library metadata. New uploads still pass through
`StoreMediaAsset`, may receive album memberships, and are persisted only when the editor action is submitted.

`ContentBodyPreviewRenderer` builds the homepage featured-news teaser from complete sanitized Body blocks. It keeps the
full body out of the initial response when more blocks exist, while the ordinary plain excerpt remains available to
archives and SEO fallback.

`GenerateSitemap` renders the catalog through `SitemapXmlRenderer` and atomically publishes `public/sitemap.xml` only
after the complete document passes same-origin and single-file protocol limits. Duplicate canonical URLs are emitted
once, localized alternatives include real HTML language codes plus `x-default`, and failures leave the previous file
untouched. The command and scheduled runs share `ContentOperationsLogger`.

`PublishDueContent` normalizes due scheduled entries to the explicit Published status in a bounded batch. It locks and
rechecks each candidate transactionally, preserves the editorial publication timestamp, emits
`ContentEntryPublished` once per successful transition, and records transitions, failures, and batch summaries through
`ContentOperationsLogger`. Public visibility remains based on the time-aware `effectivelyPublished` scope.
