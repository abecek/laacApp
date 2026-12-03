# Content System

The Content context stores public CMS data in the Laravel `app` database, never in the TFS/game database. It provides
localized content and SEO, a protected News/Changelog editor, categories, rich-content rendering, locale-aware preview
and system-page SEO administration.

## Public Content

Implemented public reads include:

- latest News on the homepage;
- paginated News and optional Changelog archives;
- localized detail routes under the public locale prefix;
- draft, scheduled, and published workflow filtering;
- requested-locale lookup with base/fallback resolution;
- escaped `plain_text` and sanitized `html` body rendering.

The default locale remains unprefixed. CMS-owned slugs are localized even though framework-owned route segments remain
stable: for example, `/news/welcome-to-laac` may switch to `/pl/news/witamy-w-laac`.

The homepage shows the latest published news. Readers can expand the featured article and browse older news with
Livewire pagination. Archive cards display an excerpt when the editor provides one. The homepage, archive headings,
controls, publication dates and empty states follow the active English, Polish or Brazilian Portuguese locale.
Editorial translations follow the content fallback rules.

### Public Changelog

**System Settings → Portal & Content → Homepage and lists → Public Changelog** controls the archive and entry routes.
The default is enabled. To supply a deployment value, set `PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_ENABLED` in
`.env`. A saved setting in System Settings takes precedence.

When disabled, Changelog entries and archives return 404 in every public locale. Changelog links disappear from
public menus, including on mobile, and the SEO catalog excludes Changelog URLs. Saving the visibility change refreshes
an existing LAAC-managed sitemap. For a deployment-only change, run `php artisan seo:sitemap:generate` after applying
configuration if LAAC owns the sitemap.

Admins with the existing content permissions can still edit, schedule and privately preview Changelog entries. The
private preview is signed and excluded from indexing. Re-enabling the module restores public access to effectively
published entries and restores active Changelog navigation links.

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
`effectivelyPublished` persistence scope. Creating a non-draft entry, changing publication status, or changing
`published_at` requires the separate `content.publish` permission. Ordinary copy edits may still be saved through
`content.update` without changing publication timing. Once News or Changelog entries are effectively public, their
localized slugs stay locked until a slug history and redirect mechanism exists.

### Scheduled Publication Normalization

The idempotent, bounded `content:publish-due` command changes entries whose status is `scheduled` and whose
`published_at` is due to the stored `published` status. Laravel Scheduler runs it without overlapping every ten minutes
by default. Each candidate is locked and rechecked in its own transaction, so concurrent or repeated runs cannot
repeat a transition. Every successful transition emits one `ContentEntryPublished` application event.

Public visibility must continue to use the current effective-publication rule and treat due `scheduled` entries as
visible even if the scheduler is delayed or unavailable. The command therefore normalizes persisted workflow state; it
must not become a prerequisite for timely public availability. Publication events may later drive side effects such as
sitemap refreshes, cache invalidation, webhooks, Discord announcements, or queued notifications. Public `GET`/`HEAD`
requests must never perform this status mutation.

The operational defaults are:

```dotenv
PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED=true
PORTAL_CONTENT_ADVANCED_PUBLICATION_SCHEDULE="*/10 * * * *"
PORTAL_CONTENT_ADVANCED_PUBLICATION_BATCH_SIZE=100
```

Operators may run `bin/artisan content:publish-due` manually. Per-entry transitions and failures, batch summaries, and
command-level failures are written to `storage/logs/content-operations.log`; no content body or localized copy is
included in the log context.

## Body Formats

Existing migrated content remains escaped plain text. Content saved through the Filament RichEditor is sanitized on
the server and stored as HTML:

- `plain_text` is rendered with escaped Blade output and preserved line breaks;
- `html` is rendered only through the shared `ContentBodyRenderer` after `ContentHtmlSanitizer` has removed unsafe
  elements, attributes, and URL schemes.

The rich editor supports headings, lists, quotes, code, links, horizontal rules, managed images, and controlled text alignment. Only
the `text-align` values emitted by the editor are retained from inline styles; unrelated CSS and event attributes are
discarded. Public CSS supplies explicit typography for this sanitized markup. The featured
homepage item derives its collapsed rich preview directly from Body. The preview keeps the first configured number of
complete top-level HTML blocks or plain-text paragraphs, so it never truncates inside a tag. The complete body is not
included in the homepage response until **Show More** is used, avoiding downloads for images hidden below the preview.
Short bodies render in full without an unnecessary expand control.

In **CMS Pages**, **News** and **Changelog**, use **Table** in the Body toolbar. Select a cell to add or remove rows
or columns, change the header, merge or split cells, or delete the table. Tables are saved with the selected translation.
Wide tables scroll horizontally within the table region in the public portal and the CMS preview. The editor and
the portal use the same scrollbar styling.

Livewire represents RichEditor HTML as a nested Tiptap document while editing. `LIVEWIRE_MAX_NESTING_DEPTH` defaults to
`20`, retaining a finite payload guard while allowing legitimate nested lists and inline node attributes. If a document
still exceeds that limit, the central exception handler keeps persisted content unchanged, returns a safe operator
message instead of a debug exception, and writes `content_editor.payload_nesting_rejected` to the content operations
log without recording the property path, editor body, or request payload.

**Edit HTML source** is a native RichEditor toolbar action. It opens the current Tiptap document in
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
code, pre, ul, ol, li, img, hr, br, table, colgroup, col, thead, tbody, tfoot, tr, th, td
```

`Apply source` rejects every other element with a field-level error that names the unsupported tags and leaves the
modal open. Element matching is case-insensitive. Escaped text such as `&lt;script&gt;` is content, not an HTML element,
and is therefore not rejected as a tag.

Allowed attributes are deliberately narrower than the element list: links may use `href`, `target`, and `title`, ordered
lists may use `start`, and images may use `src`, `alt`, `title`, `data-id`, `width`, `height`, and `loading`. The controlled
table cell attributes are `colspan`, `rowspan`, and numeric editor column widths (`colwidth` or `data-colwidth`). The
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

The central **Media Library** stores reusable editorial images. News, Changelog, CMS Pages, and
Agreements are its first consumers, not a closed allowlist. A new consumer implements `MediaAssetUsageSource` and is
registered in `MediaAssetUsageCatalog`; storage, deletion safety, and the RichEditor do not need domain-specific
branches. Support ticket attachments remain a separate private retention domain and are not Media Library assets.

The RichEditor action can select an existing library image or upload a new JPEG, PNG, or WebP file when the current
admin has the corresponding media permission. Uploads are decoded and re-encoded through GD to validate their actual
format, remove embedded metadata, enforce byte/dimension/pixel limits, and create a bounded thumbnail. SVG and arbitrary
files are rejected. Alternative text remains required per use; the optional library display name describes the asset,
not its presentation in an individual document.

Saved HTML embeds the immutable asset UUID in `data-id`, never a filesystem path. `media_assets` and
`media_asset_variants` retain the current disk and path separately. Rendering resolves the UUID and generates a URL
through the recorded Laravel Filesystem disk, so copying an asset to S3, another server, or another compatible storage
adapter and updating its storage metadata does not require rewriting saved content. The default is local storage, but
the model supports different disks per asset and variant. Provider-specific credentials and public URL behavior belong
to Laravel filesystem disk configuration. Legacy path-based `data-id` values remain readable; no migration of disposable
development uploads is required.

The default storage configuration is:

```dotenv
MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_ENABLED=true
CONTENT_MEDIA_DISK=public
CONTENT_MEDIA_DIRECTORY=content/media
MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_MAX_IMAGE_SIZE=5MiB
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_WIDTH_PX=12000
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_HEIGHT_PX=12000
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_PIXELS=40000000
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_THUMBNAIL_EDGE_PX=480
```

The `public` disk requires `bin/artisan storage:link` for the default local filesystem driver. Production must keep the
configured disk durable across releases. Do not point the content directory at support attachments or another domain's
files.

Removing an image from one document does not delete its library asset. Library deletion first asks every registered
usage source for references and refuses to retire an asset that is still used. An unused asset is soft-deleted and can
be restored during the grace period; physical originals and variants are purged later. The same cleanup also retains
the legacy path scanner for pre-library uploads. Library-owned files, including soft-deleted but not yet purged assets,
are protected from that scanner.

These references are inspectable from the Media Library asset edit screen. The screen renders the
full original plus every current variant and exposes dimensions, byte size, MIME type, disk, path, and SHA-256 metadata.
Its usage grid lists every reference returned by `MediaAssetUsageCatalog` and resolves known sources to permission-aware
Filament edit links for News, Changelog, CMS Pages, and Agreements. Unknown or inaccessible consumers still appear as
plain usage cards, so adding a future usage source does not make deletion protection or inspection silently incomplete.
When deletion is blocked, the admin notification reports the complete usage count, the first three usage labels, and
the remaining count instead of attaching an invisible validation error to the confirmation modal.

Reusable internal albums use `media_albums` and the `media_album_asset` many-to-many relation.
Albums organize the library only: they do not change asset UUIDs, storage paths, delivery URLs, content usages, cleanup,
or public visibility. An asset may belong to several albums, and deleting an album cascades only its pivot rows. The
Media Library form assigns existing albums during upload and editing; its table exposes album badges, display-name
search, MIME and upload-date filters, a searchable album filter, and the virtual **Unfiled** option for assets without
memberships. Bulk add/remove operations target one album at a time, are idempotent, skip retired assets, and preserve
all unrelated memberships. A separate **Media Albums** resource provides name search, asset counts, creation, rename,
and deletion.
The album edit page presents current memberships as paginated thumbnail tiles. Its header action opens a modal with a
separately paginated, searchable grid of unattached active assets; unnamed assets use their numeric ID as a visible
fallback. Add/remove operations update only the pivot relation, reuse `MediaAlbumEditor`, and keep the underlying asset,
variants, storage objects, and published-content usages unchanged.

The RichEditor uses a reusable visual library picker in a wide modal. The picker
shows 48 thumbnail-only tiles per page, uses a 300 ms debounced server-side search across display name, numeric ID, and
UUID, and filters by a real album or the virtual **Unfiled** group. There is no fixed "most recent assets" ceiling.
Unnamed images use `Image #ID`; full labels, dimensions, and MIME type remain available in the tile tooltip. The
current UUID is presented separately and remains selected when search, filtering, or pagination moves it outside the
visible result set.

The modal separates existing-library selection from new upload. Uploads may receive a display name and album
memberships and become the inserted selection only when the action is submitted, so cancelling the modal does not
leave an orphaned asset. Alternative text remains a required per-document field outside both library name and album
metadata. The grid supports keyboard selection and focus movement, responsive column counts, and Filament light/dark
colors. Browsing and uploading continue to use `content.media.view` and `content.media.upload`; no picker-specific ACL
or database schema was added.

The Media Library blocks deletion of images referenced by Item Shop offers, including bundled items and cosmetic
previews. The deletion message lists the products using the asset, and scheduled cleanup protects retired assets
that still have references.

Cleanup is intentionally opt-in:

```dotenv
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED=false
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_SCHEDULE="30 3 * * *"
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_GRACE_TIME=1d
MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_BATCH_SIZE=100
```

When enabled, Laravel Scheduler runs `content:media:cleanup` without overlapping. The command can also be run through
`bin/artisan content:media:cleanup`; it is a no-op while disabled. Library purge summaries, legacy orphan summaries,
deleted paths, and failures go to `storage/logs/content-operations.log`. Because cleanup deletes public files
permanently, keep the grace period non-trivial, verify backups/storage lifecycle independently, and test configuration
or disk migrations before enabling it.

## Admin Editor

Filament exposes these permission-protected areas under the stable configured admin path:

- **Content Entries** manages News and Changelog drafts, scheduling, publishing, localized EN/PL/BR copy, rich text,
  per-translation SEO data, soft deletion, and restoration;
- **Content Categories** manages localized categories scoped permanently to News or Changelog;
- **CMS Pages** manages category-free pages with their own list and form while reusing publication, rich text,
  managed-media, preview, localization, SEO, and audit infrastructure;
- **Navigation** manages localized links, sections and panels for the public portal;
- **Announcements** manages localized global plain-text banners and their visibility windows;
- **Media Library** uploads, previews, organizes into reusable albums, renames, retires, and restores editorial images;
- **Media Albums** creates, renames, counts, and removes internal asset groupings without deleting their images;
- **SEO Pages** edits indexability and localized title/description for code-owned system routes and registers manual
  existing public paths. Seeded identity cannot be deleted; manual records can be deleted with confirmation;
- **SEO Catalog** is the read-only inventory of currently indexable canonical URLs consumed by sitemap generation.

The separate **Agreements** resource reuses the same rich editor, HTML policy, sanitizer, renderer, and managed-media
infrastructure while retaining its own versioning, acceptance, publishing permissions, and audit model. The shared
editor factory requires each caller to enable or disable image uploads explicitly.

Media Library access uses `content.media.view/upload/update/delete`. These permissions are independent from permissions
of the consuming content type: for example, editing News does not by itself authorize creating a new library asset.
Album browsing follows `content.media.view`; album CRUD, asset membership editing, and bulk organization use
`content.media.update`. An administrator with upload permission may assign existing albums while creating an asset.

### Public Gallery

Enable **Public gallery** under **System Settings → Media, Gallery & Downloads → Public gallery** to expose
`/gallery` and its localized album pages. The **Gallery** panel appears below **Server** on desktop and below the
main page content on mobile. **Gallery panel** controls its visibility. The equivalent environment keys are
`MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_ENABLED` and `MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_ENABLED`.
The gallery defaults to disabled and its sidebar setting defaults to enabled. Each page load picks one of the
selected published albums at random. Desktop and mobile share that choice. If no selected album is public,
the sidebar uses the first published album in gallery order. The panel shows up to six thumbnails
with arrows to switch photos. Clicking a thumbnail opens the photo viewer on the current page. The viewer can
browse the photos shown in the panel.

**Photo rotation interval** sets the time between automatic photo changes. The settings catalog default is `7s`.
The PHP configuration uses `5s` as its fallback while the setting has no synced default or explicit value.
The environment key is `MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME`. Set the interval to `0s`
for manual navigation with the arrows. Autoplay pauses while the carousel is hovered or focused, or while a
photo viewer is open, and respects the browser's reduced-motion preference.

In **Content → Media Albums**, open an album and select **Gallery publication**. Set its public slug, order and
localized title and description. Add existing album images to **Gallery photos**, enable the photos you want to
publish and drag them into order. Each photo has one alt text in the default language, shared by all gallery
languages. The editor suggests the image name, which you can override. Choose a cover or use the first published
photo. The default locale requires an album title. **Publish album** makes the selected photos eligible
for the public portal. Enable **Use this album in the Gallery sidebar** on each album you want in the rotation.
**Preview gallery album** opens the saved selection privately, including for draft albums and while the module is off.

In **Media Library**, choose **Private gallery image** during upload for files that need controlled public delivery.
These originals and thumbnails live on the private local disk under `gallery/media`. Keep that directory in the
deployment's persistent storage and backups. Public gallery image URLs authorize the requested album, photo and
variant on every request. The editor's image picker excludes private gallery images. Existing editorial images retain
their Media Library URLs and access rules, including when they are added to a gallery and later hidden there.

Editing gallery publication and removing published photos require `content.gallery.publish`. Changes to publication
and sidebar selection are audited. The public listing paginates albums and photos and loads an original when the
viewer opens it. The sitemap includes public gallery pages and the album translations with real titles. Regenerate the
sitemap after changing gallery visibility to refresh the deployed XML immediately.

### CMS Pages

The permanent [Downloads page](downloads.md) uses a fixed public path and a movable library block in the CMS editor.

CMS Pages use `/pages/{slug}` for the default locale and `/{locale}/pages/{slug}` otherwise. This explicit prefix
keeps system routes unambiguous. Pages have no category or excerpt. If their SEO description is empty, a bounded
plain-text description is derived from sanitized Body content. Draft and future pages fail closed with `404`; locale
fallback, canonical URLs, real `hreflang` alternatives, SEO Catalog entries, and sitemap inclusion follow the same
rules as other localized content. Editors can change published CMS Page slugs. The base slug is required. Clearing a
translation's slug uses the base slug on save. CMS Page navigation links follow the saved slug and the existing
sitemap is regenerated after a slug change when sitemap generation is enabled. Previous slugs have no redirect history.
The CMS Page editor shows a notification when validation blocks a save and opens the affected language tab for a
localized field error. Database write errors keep the form open and log `content_editor.cms_page_save_failed`
without recording the query or form content.

Announcements contain localized plain-text title/message/link labels, an `info`, `success`, `warning`, or `danger`
tone, an optional HTTP(S) URL, and optional start/end timestamps. Visibility is evaluated on every request rather than
by the scheduler. A dismissible banner can be closed for the current page view.

An empty optional locale tab does not create a translation. A started translation must contain both title and slug.
In CMS Pages, an optional translation with a title and an empty slug uses the base language slug at save time.
The same slug can appear in multiple locales. Each locale reserves a slug for a single page.
Entry/category type cannot be changed after creation. Preview links are temporary signed admin URLs, require
`content.view` for News/Changelog or `content.pages.view` for CMS Pages, follow the translation tab currently selected
in the editor, render the real public theme, and always send both HTML and HTTP `noindex, nofollow` directives. The rich
editor has a larger vertically resizable editing area; excerpt and SEO fields explain their public fallback behavior.
Its source action is available independently in every locale tab and always edits the body belonging to that tab.

CMS Pages have their own `content.pages.view/create/update/publish/delete` permission family. General
`content.*` permissions continue to protect News, Changelog, and categories and do not grant CMS Page access.

## Public Navigation

Open **Content → Navigation** and choose **Topbar**, **Left sidebar**, **Right sidebar**, or **Footer**. **Add link**
opens the editor for the selected region. Sidebar links belong to a section or a panel. Open **Content → Navigation
sections** to add a translated title, set its order, hide it, or remove an empty section or panel. The built-in **Account** and
**Server** panels appear above custom right-sidebar panels. The default left sections are **Content** and **World**.
Create other sections when there are pages to link to.

Edit an existing link to change its label, placement, order, or visibility. To drag links into a new order, select a
placement in the **Reorder within** filter and use the reorder control. Links can have one level of children.
Moving a parent moves its children. Move or remove children before deleting their parent. Empty or hidden sections
and panels are omitted from the portal. Hiding the last link in a region leaves the region empty.

Links can target allowlisted system routes, CMS Pages, or external HTTP(S) URLs. The selected audience, CMS
publication state and module flags control visibility. Account routes remain available to signed-in players only.
External new-tab links use `noopener noreferrer`. **Preview navigation** shows the saved placements and labels for
the chosen language and audience. Desktop and mobile use the same configuration.

The editor uses `navigation.view` for reading and `navigation.update` for changes. Link changes, reordering and
section create/update/delete events go to the admin audit. Public navigation is cached by language and audience.
Edits invalidate that cache, as do CMS Page changes and scheduled Page publication through the publication event.

## SEO Registry

System pages and manually registered paths that are not CMS records live in `seo_pages` with per-locale metadata in
`seo_page_translations`.
`SeoPageSeeder` registers these stable keys:

```text
public.home
public.news.index
public.changelog.index
public.server-rules
```

The seeder is idempotent. It may repair a technical route name but does not overwrite editorial indexability or SEO
copy. `DatabaseSeeder` runs this safe system seeder; `ContentDemoSeeder` remains local/testing-only and manual.

Admins with `content.seo.update` can use **Add new** to register an existing default-locale path.
The operation stores `source=manual`, a unique technical key and a unique normalized path; it never creates the public
page or route. Locale-prefixed catalog URLs are derived from that path, so keep the record non-indexable until the base
and intended localized routes are real. Manual key/path identity is immutable after creation. Unlike seeded records,
manual records expose **Delete**, which opens a confirmation modal and removes their translations through the database
foreign key. System records deliberately expose no delete action: deactivate them instead, because the seeder owns
their identity. Manual SEO metadata is catalog data; the referenced public implementation remains responsible for
rendering its own matching metadata until it is integrated as a code-owned route or CMS Page.

`SeoPageCatalog` combines:

- active/indexable system routes and manually registered paths;
- effectively published, indexable content translations.

Each result contains its source, locale, canonical URL, language alternates, SEO title/description, and `lastmod`
source timestamp. The SEO Catalog admin page displays the same results in a searchable, sortable, filterable,
paginated Filament table. Deactivating a system SEO record or changing it to `noindex` removes it from that catalog and
makes the corresponding public route emit `noindex, nofollow` without canonical or language-alternate links. The route
itself remains available because route identity is code-owned.

`bin/artisan seo:sitemap:generate` serializes the catalog to `public/sitemap.xml`. Every URL contains `lastmod` and its
available `xhtml:link` language alternatives, using configured HTML language codes and `x-default`. Publication is
atomic: the complete XML is validated and written beside the destination before rename, and failure leaves the prior
file untouched. The renderer rejects URLs outside the configured `APP_URL` origin, skips duplicate canonical URLs, and
fails rather than publishing a document beyond the 50,000 URL or 50 MiB single-sitemap limits. `robots.txt` advertises
the absolute sitemap URL while generation is enabled.

Scheduler and settings changes share a publication lock for the sitemap file. Generation is enabled by default and
scheduled nightly:

```dotenv
PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED=true
PORTAL_CONTENT_ADVANCED_SITEMAP_SCHEDULE="0 2 * * *"
```

The cron expression uses the Laravel scheduler/application timezone. Operators may run the command manually even when
scheduled generation is disabled. Summary counts and failures are written to `storage/logs/content-operations.log`.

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
PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT=5
PORTAL_CONTENT_HOMEPAGE_LISTS_FEATURED_PREVIEW_BLOCKS=5
PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_PER_PAGE=10
PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_PER_PAGE=10
```

The featured preview block count is clamped between 1 and 10. Excerpt remains a plain-text persistence and editor field
for archive summaries, detail-page introductions, and the meta-description fallback. It intentionally remains part of
the content model; only the featured homepage preview is derived directly from Body.

Locales come from the central `PUBLIC_LOCALES`, `PUBLIC_DEFAULT_LOCALE`, and `PUBLIC_FALLBACK_LOCALE` configuration.
Content does not introduce a second competing locale configuration.

The current CMS deliberately does not add:

- rich-text excerpts; excerpt remains plain text while the homepage preview is derived from Body;
- slug history and redirects;
- sitemap indexes and automatic splitting beyond the single-file protocol limits.

Those concerns belong to later content-history and large-sitemap milestones. Server Rules already reuses the body
editor/renderer while agreement versions retain their dedicated acceptance and versioning domain.
