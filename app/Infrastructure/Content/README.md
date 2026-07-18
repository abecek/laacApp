# Content Infrastructure

`EloquentPublicPostReader` resolves localized entry/category translations from the application database, applies the
configured base/fallback locale order, filters effective publication state, and maps persistence records to public
DTOs. `SystemSeoPageProvider` and `ContentSeoPageProvider` expose canonical localized URL records for the shared SEO
catalog. Future media storage and sanitized rich-text rendering adapters belong here when the admin write side arrives.
