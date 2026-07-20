# Content Infrastructure

`EloquentPublicPostReader` resolves localized entry/category translations from the application database, applies the
configured base/fallback locale order, filters effective publication state, and maps persistence records to public
DTOs. `SystemSeoPageProvider` exposes seeded routes and manually registered existing paths, while
`ContentSeoPageProvider` exposes canonical localized content URLs for the shared SEO catalog.
`EloquentSystemSeoMetadataReader` supplies localized, fallback-aware metadata for public system pages. Rich
HTML is sanitized before persistence and rendered through the shared application renderer. CMS images use Laravel's
configured public filesystem disk and randomized filenames inside the dedicated content-media directory. Sanitization
retains only managed image references and the editor's allowlisted text alignment values while removing unrelated CSS.
