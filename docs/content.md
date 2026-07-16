# Content System

The current content system is a read-only public foundation for news and changelog pages. It stores content in the Laravel application database through the explicit `app` connection. It does not read from or write to the TFS/game database.

## Current Scope

Implemented public read-side features:

- latest news on the homepage
- paginated news listing at `/news`
- news detail pages at `/news/{slug}`
- paginated changelog listing at `/changelog`
- changelog detail pages at `/changelog/{slug}`
- draft and future publication filtering
- escaped plain-text body rendering

The public pages use the theme resolver and do not hardcode `themes.main` view paths in routes or controllers.

Detail pages should use a generic `Back` label. When the user arrives from a local list page, the Back URL should preserve that previous URL, including pagination query parameters. If no safe local previous URL is available, detail pages should fall back to their default listing route, such as `/news` or `/changelog`.

## Public Configuration

Milestone 4.4 adds configuration values for public content pagination:

```dotenv
CONTENT_HOMEPAGE_NEWS_LIMIT=5
CONTENT_NEWS_PER_PAGE=10
CONTENT_CHANGELOG_PER_PAGE=10
```

These values are read from `config/content.php` and normalized by `ContentPublicConfiguration`. Invalid values fall back to defaults, and valid numeric values are clamped to a safe range.

This is not a database-backed settings system yet. Future admin-managed content settings should move through the Configuration context instead of reading environment variables directly from UI classes.

## Demo Content Seeder

Milestone 4.3 adds deterministic local demo data so the public content pages can be tested without an admin panel.

Run the seeder locally:

```bash
docker compose exec php-fpm php artisan db:seed --class=ContentDemoSeeder
```

The seeder creates:

- one news category
- one changelog category
- 23 published news posts
- 7 published changelog entries
- one draft news post
- one future news post
- one draft changelog entry
- one future changelog entry

The seeder uses stable slugs and `updateOrCreate()`, so it can be run multiple times without duplicating demo records.

## Safety

`ContentDemoSeeder` is intended only for local and testing environments. It refuses to run in production-like environments.

The seeder is not called automatically from `DatabaseSeeder` at this stage. Run it manually when local demo content is needed.

## Rendering

Content body is still plain text. Public detail pages render it with escaped Blade output:

```blade
{{ $post->body }}
```

The body container uses `white-space: pre-line` styling through Tailwind's `whitespace-pre-line` utility.

Raw HTML rendering is intentionally not implemented.

## Presentation Rules

Milestone 4.5 keeps public content presentation inside reusable main-theme Blade partials under:

```text
resources/views/themes/main/partials/content
```

Public news and changelog pages should prefer these partials for repeated presentation concerns:

- section headers
- post metadata
- listing cards
- empty states
- escaped plain-text body blocks
- generic Back links
- Livewire list loading overlays

Livewire pagination should remain dynamic and use the main-theme pagination view. Pagination links may update the `page` query parameter, but they should update only the listing component and scroll back to the relevant content section, not the top of the full page.

Homepage featured news may show an escaped plain-text body preview with `See More` / `Show Less`. The preview limit is configured through `CONTENT_HOMEPAGE_FEATURED_BODY_LIMIT`. The expanded body should animate smoothly and `Show Less` should return the user to the top of the current featured article.

## Not Implemented Yet

The current content context does not include:

- Filament CRUD resources for content
- image uploads
- Markdown rendering
- BBCode rendering
- rich text editor
- comments
- tags
- SEO or OpenGraph metadata
- game database integration

## Planned CMS Direction

The planned CMS should remain a structured content editor, not a full page builder. Its first admin-managed use cases are news and changelog entries, with later reuse for the downloads page body. Server rules are intentionally excluded from the generic content entry model because they have agreement-specific versioning and acceptance requirements.

Milestone 9.0 should introduce Filament CRUD for news and changelog content. The preferred editor is the native Filament `RichEditor`, because the CMS needs HTML/WYSIWYG authoring for individual content bodies, but does not need a full custom block/page-builder system. If the native editor later proves too limited, a richer Tiptap-based editor can be evaluated separately.

Rich text content must be rendered through one shared sanitizer/renderer. Public Blade views should not output stored rich text directly with scattered raw HTML statements. The public theme should provide a shared `.content-body` styling surface so rich content remains visually consistent with the site.

### Planned Content Model

The CMS should support translated versions as separate records linked by a shared group. Avoid storing all translations as JSON inside one row for the initial implementation.

Planned structure:

```text
content_groups
- id
- type
- created_at
- updated_at

content_entries
- id
- group_id
- type
- locale
- category_id nullable
- status
- title
- slug nullable
- excerpt nullable
- body
- published_at nullable
- created_by_admin_user_id nullable
- updated_by_admin_user_id nullable
- created_at
- updated_at
```

Content type rules:

- `news`: multiple entries, localized slug required.
- `changelog`: multiple entries, localized slug required or generated.
- `downloads`: singleton-style body per locale, planned for a later milestone.
- `server_rules`: not stored as generic content entries.

### Locale And Fallback

Content locales should be configurable:

```dotenv
CONTENT_LOCALES=en,pl
CONTENT_DEFAULT_LOCALE=en
CONTENT_FALLBACK_LOCALE=en
```

English is the default fallback language unless configuration says otherwise. Public content lookup should first try the active locale, then fall back to the configured fallback locale. Fallback must only use published content whose publication date is active. If neither the active locale nor fallback locale has a published entry, the page should return `404`.

Admin UI should make translation state visible for each content group, for example:

- `en`: published/edit
- `pl`: draft/edit
- missing locales: create translation

Useful admin actions:

- create missing translation
- copy content from another locale
- publish now
- schedule publication
- unpublish
- preview draft or scheduled content

### Publishing Workflow

Planned statuses:

```text
draft
published
scheduled
```

Public pages should show only entries that are effectively published. Scheduled content should become visible when `published_at <= now()`.

Preview should be admin-only and should render through the public theme so admins can verify the final presentation before publishing.

### Permissions And Audit

Planned permissions should be scoped by content type and action, for example:

```text
content.news.view
content.news.create
content.news.update
content.news.publish
content.news.delete

content.changelog.view
content.changelog.create
content.changelog.update
content.changelog.publish
content.changelog.delete
```

Admin activity logs should record at least create, update, publish, schedule, unpublish, delete, and translation creation actions.

### Server Rules

Server rules should use the shared rich text editing and rendering approach, but they should keep a separate domain model because they include:

- versioned agreement content
- required and optional agreement types
- effective versions
- user acceptance history
- the accepted version shown in admin/public account views
- potential forced re-acceptance when a required agreement version changes

The future server rules editor should edit rich text on agreement versions, not generic content entries.
