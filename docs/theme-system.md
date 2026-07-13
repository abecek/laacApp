# Theme System

The public theme system provides the first Blade foundation for the Open Tibia Account Maker portal. It is intentionally small in Milestone 3: the goal is to make theme view resolution explicit without introducing theme plugins, database-backed settings, or admin configuration.

## Initial Structure

The first theme is `main`:

```text
resources/views/themes/main/
├── layouts/
│   └── app.blade.php
├── pages/
│   └── home.blade.php
└── partials/
    ├── footer.blade.php
    ├── header.blade.php
    ├── left-sidebar.blade.php
    ├── right-sidebar.blade.php
    └── sticky-topbar.blade.php
```

The layout owns the shared public portal regions:

- large header area for future logo and artwork
- sticky topbar for quick links and future server information
- left sidebar for grouped navigation
- central content area for the current page
- right sidebar for account, download, and server placeholders
- footer

The current views contain placeholder content only. They do not load account, character, guild, news, server, or game database data.

## Main Theme

`main` is the base public theme and the fallback theme for future child themes. It should remain complete enough that any public page can render when a child theme omits an override.

New public pages should be added under `resources/views/themes/main/pages`. Shared layout fragments should be added under `resources/views/themes/main/partials`.

## View Resolution

Theme view names are resolved through:

- `App\Domain\Theme\ThemeViewResolverInterface`
- `App\Application\Theme\ResolveThemeView`
- `App\Infrastructure\Theme\BladeThemeViewResolver`

Routes and future controllers or Livewire components should use the application service instead of building Blade paths manually.

The resolver supports:

- active public theme from `config/themes.php`
- default active theme `main`
- fallback theme `main`
- safe resolution for page, layout, and partial names
- fallback to `main` when a selected child theme does not provide a view

Unsafe names with empty values, path separators, or parent directory traversal are rejected before they can be converted into Blade dot notation.

## Future Inheritance

Future themes may live next to `main`, for example:

```text
resources/views/themes/dark/
```

If `PUBLIC_THEME=dark` and `themes.dark.pages.home` does not exist, the resolver returns `themes.main.pages.home`. This keeps child themes small and allows them to override only the views they need.

## Future UX Polish

Milestone 8.3 should standardize hover cursor behavior for public links and buttons. Public links currently show the
pointer cursor on mouseover, while many button elements keep the default cursor. The milestone should make clickable
buttons and link-like controls use a consistent pointer cursor, without changing disabled button behavior.

## Intentionally Not Implemented Yet

Milestone 3 does not include:

- database-backed active theme settings
- Filament theme configuration UI
- theme package discovery
- theme assets, manifests, or per-theme build pipelines
- account, login, register, character, guild, news, CMS, highscores, or server-stat features
- game database reads from public views
- pixel-perfect fantasy artwork
