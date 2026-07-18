# Content Application

This context contains localized public news/changelog read use cases, DTOs, reader contracts, and bounded public
pagination configuration. Public DTOs expose the requested/resolved locale, fallback state, real translation slugs,
SEO metadata, indexability, and translation update time without leaking Eloquent models.

`SeoPageCatalog` aggregates system-route and CMS-content providers into the read contract intended for the future SEO
admin inventory and sitemap generator. It exposes only canonical, indexable, actually translated URLs; a displayed
fallback does not create a synthetic sitemap locale.
