# Content Application

This context contains localized public news/changelog read use cases, DTOs, reader contracts, and bounded public
pagination configuration. Public DTOs expose the requested/resolved locale, fallback state, real translation slugs,
SEO metadata, indexability, and translation update time without leaking Eloquent models.

`SeoPageCatalog` aggregates system-route and CMS-content providers into the read contract intended for the future SEO
admin inventory and sitemap generator. It exposes only canonical, indexable, actually translated URLs; a displayed
fallback does not create a synthetic sitemap locale. `ContentEntryEditor`, `ContentCategoryEditor`, and
`SystemSeoPageEditor` own permission checks, validation, transactions, sanitization, and safe audit events for the
Filament write side. `SystemSeoMetadataReaderInterface` keeps public layout metadata independent of Eloquent.
Rich HTML rendering keeps editor formatting explicit and safe, publication errors remain field-level validation
feedback, and the admin SEO catalog exposes the same indexable provider output through a native Filament table. The
Filament source editor validates tags through the same explicit HTML policy that configures application-level
sanitization, then modifies the existing RichEditor state without bypassing save-time defense in depth.
