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

This milestone does not include:

- Filament admin panel
- admin CRUD for content
- image uploads
- Markdown rendering
- BBCode rendering
- rich text editor
- comments
- tags
- SEO or OpenGraph metadata
- game database integration
