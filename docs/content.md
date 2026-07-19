# Content System

The Content context stores public CMS data in the Laravel `app` database, never in the TFS/game database. Milestone 9.0
introduced the localized data and SEO foundation. Milestone 9.1 adds the protected News/Changelog editor, categories,
preview, and system-page SEO administration while preserving the existing public URLs. Milestone 9.1.1 polishes the
editor workflow, rich-content rendering, locale-aware preview, and SEO catalog usability.

## Public Content

Implemented public reads include:

- latest News on the homepage;
- paginated `/news` and `/changelog` archives;
- localized detail routes under the public locale prefix;
- draft, scheduled, and published workflow filtering;
- requested-locale lookup with base/fallback resolution;
- escaped `plain_text` and sanitized `html` body rendering.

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

Selecting `published` with an empty publication time sets it to the current time. A future time is rejected inline and
must use `scheduled`; a scheduled entry still requires an explicit publication time.

Admin write actions validate transitions through `ContentPublicationPolicy`. Public queries use the shared
`effectivelyPublished` persistence scope. Changing a draft to `published` or `scheduled` requires the separate
`content.publish` permission. Once an entry is effectively public, its localized slugs stay locked until a future slug
history and redirect mechanism is implemented.

## Body Formats

Existing migrated content remains escaped plain text. Content saved through the Filament RichEditor is sanitized on
the server and stored as HTML:

- `plain_text` is rendered with escaped Blade output and preserved line breaks;
- `html` is rendered only through the shared `ContentBodyRenderer` after `ContentHtmlSanitizer` has removed unsafe
  elements, attributes, and URL schemes.

The rich editor supports headings, lists, quotes, code, links, horizontal rules, managed images, and controlled text alignment. Only
the `text-align` values emitted by the editor are retained from inline styles; unrelated CSS and event attributes are
discarded. Public CSS supplies explicit typography for this sanitized markup. The featured homepage item shows its
plain excerpt while collapsed and the complete rendered body while expanded, so HTML is never truncated inside a tag.

Milestone 9.1.2 adds **Edit HTML source** as a native RichEditor toolbar action. It opens the current Tiptap document in
a monospaced modal and applies edited markup back to that same editor state; it does not maintain a second body field.
Applying source validates element names against the central `ContentHtmlPolicy`; unsupported tags are reported on the
modal field and keep the modal open. The same policy configures `ContentHtmlSanitizer`, which still normalizes allowed
markup and removes unsupported attributes, styles, and URL schemes when the entry is saved. Source mode therefore does
not bypass element, attribute, style, URL-scheme, input-length, permission, or audit boundaries. Applying source changes
the unsaved form state; the ordinary Save action remains required to persist it.

### HTML Source Policy

`app/Application/Content/ContentHtmlPolicy.php` is the single source of truth for source-mode validation and
save/render sanitization. The currently allowed elements are:

```text
p, h1, h2, h3, h4, h5, h6, strong, em, u, s, a, blockquote,
code, pre, ul, ol, li, img, hr, br
```

`Apply source` rejects every other element with a field-level error that names the unsupported tags and leaves the
modal open. Element matching is case-insensitive. Escaped text such as `&lt;script&gt;` is content, not an HTML element,
and is therefore not rejected as a tag.

Allowed attributes are deliberately narrower than the element list: links may use `href`, `target`, and `title`, ordered
lists may use `start`, and images may use `src`, `alt`, `title`, `data-id`, `width`, `height`, and `loading`. The controlled
`style` attribute is supported only on paragraphs and headings and keeps only `text-align` values accepted by
`ContentTextAlignStyleSanitizer`. Relative links and `http`, `https`, and `mailto` link schemes are allowed; media URLs
use only `http` or `https`. Event attributes, unrelated CSS, unsupported attributes, and unsupported URL schemes are
removed when the entry is saved. An `<img>` is retained only when its `data-id` belongs to the configured managed media
directory. Its public `src` is rebuilt from that stable path, so hand-written external images and tracking pixels are
removed even though `<img>` itself is an allowed editor element. The shared policy also owns the 500,000-character input
limit.

When editor capabilities change, update `ContentHtmlPolicy` and its tests first; do not introduce a separate tag list
in a Filament resource, validation rule, renderer, or Blade template.

Public views must never render stored HTML directly without that renderer. Content bodies are also excluded from admin
audit context.

## Content Media

Milestone 9.1.3 adds an **Insert or edit image** action to each localized Body editor. It requires the existing content
create/update permission, accepts JPEG, PNG, and WebP files, rejects SVG and other types, enforces the configured size
limit, and requires alternative text. Filament keeps a selected file temporary until the ordinary entry Save/Create
action succeeds. The final filename is randomized and the saved HTML keeps a stable `data-id` path below the dedicated
managed directory; the active filesystem disk generates the public URL. Public rendering remains responsive through
the theme's `.laac-rich-content img` rules.

The default storage configuration is:

```dotenv
CONTENT_MEDIA_ENABLED=true
CONTENT_MEDIA_DISK=public
CONTENT_MEDIA_DIRECTORY=content/media
CONTENT_MEDIA_MAX_FILE_SIZE_KB=5120
```

The `public` disk requires `bin/artisan storage:link` for the default local filesystem driver. Production must keep the
configured disk durable across releases. Do not point the content directory at support attachments or another domain's
files.

Removing or replacing an image does not delete its old file during the editor request. A separate bounded cleanup scans
all saved translation bodies and deletes only managed files with no reference older than the grace period. References
owned by soft-deleted entries count as live, preserving media for restoration. Recently abandoned uploads are protected
by the same grace period. Cleanup is intentionally opt-in:

```dotenv
CONTENT_MEDIA_ORPHAN_CLEANUP_ENABLED=false
CONTENT_MEDIA_ORPHAN_CLEANUP_SCHEDULE="30 3 * * *"
CONTENT_MEDIA_ORPHAN_GRACE_SECONDS=86400
CONTENT_MEDIA_ORPHAN_CLEANUP_BATCH_SIZE=100
```

When enabled, Laravel Scheduler runs `content:media:delete-orphans` without overlapping. The command can also be run
through `bin/artisan content:media:delete-orphans`; it is a no-op while disabled. Batch summaries, deleted paths, and
failures go to `storage/logs/content-operations.log`. Because cleanup deletes public files permanently, keep the grace
period non-trivial, verify backups/storage lifecycle independently, and test configuration changes before enabling it.

## Admin Editor

Filament exposes three permission-protected areas under the stable configured admin path:

- **Content Entries** manages News and Changelog drafts, scheduling, publishing, localized EN/PL/BR copy, rich text,
  per-translation SEO data, soft deletion, and restoration;
- **Content Categories** manages localized categories scoped permanently to News or Changelog;
- **SEO Pages** edits indexability and localized title/description for code-owned system routes without allowing route
  keys or paths to be changed;
- **SEO Catalog** is a read-only inventory of currently indexable canonical URLs that a future sitemap job will consume.

An empty optional locale tab does not create a translation. A started translation must contain both title and slug.
Entry/category type cannot be changed after creation. Preview links are temporary signed admin URLs, require
`content.view`, follow the translation tab currently selected in the editor, render the real public theme, and always
send both HTML and HTTP `noindex, nofollow` directives. The rich editor has a larger vertically resizable editing area;
excerpt and SEO fields explain their public fallback behavior. Its source action is available independently in every
locale tab and always edits the body belonging to that tab.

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
source timestamp. The SEO Catalog admin page displays the same results in a searchable, sortable, filterable,
paginated Filament table. Changing a system page or translation to `noindex` removes it from that catalog. No XML is
generated yet; a future sitemap command and cron will serialize this catalog.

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

The following editor extension is provisionally planned before the Server Rules migration:

- **Milestone 9.1.4 — Limited Rich Excerpts:** replace the plain excerpt input with a deliberately restricted rich-text
  editor. Excerpts may support basic inline emphasis and links, but must not become a second full article body. Public
  lists must render them through a dedicated sanitizer/renderer, while SEO descriptions must always receive normalized
  plain text with markup removed. Length validation must apply to the normalized textual value rather than raw HTML.

The current CMS deliberately does not add:

- rich-text excerpts;
- public CMS Page routes;
- slug history and redirects;
- sitemap XML, filesystem writes, or scheduler configuration;
- agreement/Server Rules migration.

Those concerns belong to later CMS Page, sitemap, and Server Rules milestones. Server Rules may reuse the body
editor/renderer, but agreement versions retain their dedicated acceptance and versioning domain.
