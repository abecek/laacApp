# Content Infrastructure

`EloquentPublicPostReader` resolves localized entry/category translations from the application database, applies the
configured base/fallback locale order, filters effective publication state, and maps persistence records to public
DTOs. `SystemSeoPageProvider` and `ContentSeoPageProvider` expose canonical localized URL records for the shared SEO
catalog. `EloquentSystemSeoMetadataReader` supplies localized, fallback-aware metadata for public system pages. Rich
HTML is sanitized before persistence and rendered through the shared application renderer; future media storage belongs
in a separate infrastructure adapter. Sanitization retains only the editor's allowlisted text alignment values from
inline styles and removes unrelated CSS.
