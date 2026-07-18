# Content System

The Content context stores public CMS data in the Laravel `app` database, never in the TFS/game database. Milestone 9.0
introduces the localized data and SEO foundation while preserving the existing homepage, News, and Changelog UI.

## Public Content

Implemented public reads include:

- latest News on the homepage;
- paginated `/news` and `/changelog` archives;
- localized detail routes under the public locale prefix;
- draft, scheduled, and published workflow filtering;
- requested-locale lookup with base/fallback resolution;
- escaped `plain_text` body rendering.

The default locale remains unprefixed. Existing English slugs were migrated unchanged, so current public URLs continue
to resolve after the schema migration. CMS-owned slugs are localized even though framework-owned route segments remain
stable: for example, `/news/welcome-to-laac` may switch to `/pl/news/witamy-w-laac`.

## Data Model

`content_entries` contains language-independent aggregate state:

```text
category_id nullable
type: news | changelog | page
status: draft | scheduled | published
base_locale
published_at nullable
timestamps
```

`content_entry_translations` contains one localized document per entry and locale:

```text
locale
route_scope
title
slug
excerpt nullable
body nullable
body_format: plain_text | html
seo_title nullable
meta_description nullable
is_indexable
timestamps
```

The database enforces one translation per entry/locale and one route identity per locale, route scope, and slug.
Categories use the same split through `content_category_translations`.

The migration renames the old `content_posts` aggregate to `content_entries`, backfills all existing post/category copy
as English translations, marks legacy bodies as `plain_text`, converts future published records to `scheduled`, and
only then removes the old flat localized columns.

## Locale Resolution

Public reads try translations in this order:

1. locale selected by the current public URL;
2. the entry's persisted `base_locale`;
3. `PUBLIC_FALLBACK_LOCALE`.

DTOs identify both the requested and resolved locale and expose `isFallback`. They also list only real translations and
their slugs. Fallback copy may be displayed, but it must not produce a synthetic `hreflang` or sitemap URL for a locale
without its own translation. The language switcher uses each real target-locale slug. A detail URL containing another
locale's slug receives a permanent redirect to the active locale's canonical slug.

Fallback detail pages canonicalize to the real resolved translation and emit `noindex, follow`; translations explicitly
marked non-indexable use the same robots policy. This prevents fallback duplicates from entering search results while
still allowing crawlers to follow the canonical destination.

## Publication Workflow

- `draft` is never public;
- `scheduled` requires `published_at` and becomes effectively visible when the date is due;
- `published` requires a non-future `published_at`;
- effective visibility does not depend on a cron changing the stored status.

Future admin write actions must validate transitions through `ContentPublicationPolicy`. Public queries use the shared
`effectivelyPublished` persistence scope.

## Body Formats

Existing content remains escaped plain text. The `body_format` field prepares the model for the Filament RichEditor:

- `plain_text` is rendered with escaped Blade output and preserved line breaks;
- `html` is reserved for content processed by the future shared sanitizer/renderer.

Public views must never render stored HTML directly without that renderer.

## SEO Registry

System pages that are not CMS records live in `seo_pages` with per-locale metadata in `seo_page_translations`.
`SeoPageSeeder` registers these stable keys:

```text
public.home
public.news.index
public.changelog.index
public.server-rules
```

The seeder is idempotent. It may repair a technical route name but does not overwrite editorial indexability or SEO
copy. `DatabaseSeeder` runs this safe system seeder; `ContentDemoSeeder` remains local/testing-only and manual.

`SeoPageCatalog` combines:

- active/indexable system routes;
- effectively published, indexable content translations.

Each result contains its source, locale, canonical URL, real language alternates, SEO title/description, and `lastmod`
source timestamp. No XML is generated in Milestone 9.0. A future sitemap command and cron will serialize this catalog.

`noindex` content is not eligible for the sitemap. The admin UI should normally present indexing as one coherent
decision instead of allowing `noindex` content to remain in the sitemap.

## Demo Content

Run deterministic local content with:

```bash
bin/seed ContentDemoSeeder
```

It creates English News/Changelog records covering published, draft, and scheduled states. The featured News and
Changelog entries and both categories also have real Polish and Brazilian Portuguese translations with distinct
localized slugs and SEO copy. Remaining English-only entries deliberately exercise locale fallback. Stable English
translation slugs keep repeated seeding idempotent. The seeder refuses production-like environments.

## Public Configuration

Pagination remains controlled by:

```dotenv
CONTENT_HOMEPAGE_NEWS_LIMIT=5
CONTENT_NEWS_PER_PAGE=10
CONTENT_CHANGELOG_PER_PAGE=10
```

Locales come from the central `PUBLIC_LOCALES`, `PUBLIC_DEFAULT_LOCALE`, and `PUBLIC_FALLBACK_LOCALE` configuration.
Content does not introduce a second competing locale configuration.

## Deferred Milestones

Milestone 9.0 deliberately does not add:

- Filament Content and SEO Pages resources;
- public CMS Page routes;
- RichEditor UI or raw HTML rendering;
- preview tokens;
- slug history and redirects;
- sitemap XML, filesystem writes, or scheduler configuration;
- agreement/Server Rules migration.

Those concerns belong to the following CMS admin, SEO admin, localized frontend, and sitemap milestones. Server Rules
may reuse the body editor/renderer, but agreement versions retain their dedicated acceptance and versioning domain.
