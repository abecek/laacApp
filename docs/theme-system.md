# Theme System

The public theme system resolves Blade pages, layouts, and partials through an explicit domain contract and
infrastructure adapter. Public controllers use the application resolver instead of hardcoding `themes.main` paths.

## Current Theme

The active theme defaults to `main` and is configured through:

```dotenv
PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=main
```

The main theme currently contains the shared public layout and pages for:

- homepage, news, and changelog;
- registration, login, email verification, password reset, and recovery-key email change;
- account dashboard, profile, password, security, agreements, and agreement preferences;
- authenticated and tokenized support threads;
- server rules and public support entry points.

Repeated content presentation and pagination are implemented as main-theme partials and pagination views. The layout
keeps the header, sticky topbar, sidebars, central content region, and footer consistent across public routes.

On desktop the shared main layout uses 15.3425rem and 16.245rem side columns; the central column takes the remaining
space. Mobile keeps a single content column and the collapsible navigation.

Shared Back links keep the server-validated local destination and perform normal navigation, so authentication is
checked again. `resources/js/public-back-scroll.js` restores the visited destination's scroll position, including its
exact filters and page, after clicking Back. Positions stay in tab-local session storage for up to 30 minutes
(at most 30 URLs). Missing/disabled storage falls back to ordinary navigation; native browser Back restoration is
not overridden. The link does not bypass access checks with `history.back()`.

The sticky topbar contains the implemented `en`/`pl`/`br` locale switcher. It posts a CSRF-protected language choice,
stores the encrypted preference cookie, and redirects to the server-generated localized equivalent of the current page.
System paths retain their stable English route segments; News and Changelog details switch to the real translated slug.
The layout uses locale metadata for the HTML language attribute, indexable-page canonical/`hreflang` links, and explicit
robots metadata for non-indexable or fallback pages. Shared theme shell labels use English source strings as keys in
`lang/en.json`, `lang/pl.json`, and `lang/br.json`.

## View Resolution

Theme view names are resolved through:

- `App\Domain\Theme\Contracts\ThemeViewResolverInterface`;
- `App\Application\Theme\ResolveThemeView`;
- `App\Infrastructure\Theme\BladeThemeViewResolver`.

The resolver supports:

- an active public theme from `config/themes.php`;
- `main` as the default and fallback theme;
- page, layout, and partial resolution;
- fallback to `main` when a selected child theme does not provide the requested view;
- rejection of empty, path-traversal, and separator-containing view names.

The unit contract verifies that a missing child-theme view falls back to `themes.main.pages.home` and that unsafe names
such as `../home` are rejected.

## Child Themes

Future themes may live beside `main`, for example:

```text
resources/views/themes/dark/
```

If `PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=dark` and `themes.dark.pages.home` does not exist, the resolver uses
`themes.main.pages.home`. Child themes can therefore override only selected views.

## Deferred Work

The planned [Theme Design Tokens & Reusable UI milestone](roadmap.md#107--theme-design-tokens--reusable-ui-planned)
consolidates repeated Tailwind combinations into semantic CSS variables and shared visual components. The current
view fallback does not by itself make all public styling configurable from a theme palette; shared Livewire views
and components also need to adopt that contract.

The current theme system does not include:

- database-backed theme selection or Filament theme settings;
- theme package discovery, manifests, or per-theme asset pipelines;
- production fantasy artwork or pixel-perfect visual design.

The public layout and interactive controls include themed cursors and support/security UX styling.
