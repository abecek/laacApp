# Theme System

The public theme system resolves Blade pages, layouts, partials and pagination through an application resolver.
The active theme supplies visual tokens to the public layout, including when a view is inherited from `main`.

## Current Theme

The active theme defaults to `main` and is configured through:

```dotenv
PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=main
```

The **Public theme** field under **System Settings → Portal & Content → Appearance** offers the installed theme
directories. A saved database override takes precedence over `.env`. See [Application settings](settings.md).

The main theme currently contains the shared public layout and pages for:

- homepage, news, and changelog;
- registration, login, email verification, password reset, and recovery-key email change;
- account dashboard, profile, password, security, agreements, and agreement preferences;
- authenticated and tokenized support threads;
- server rules, CMS pages, downloads and gallery;
- the public characters, guilds, wars and houses catalogues.

Repeated content presentation and pagination are implemented as main-theme partials and pagination views. The layout
keeps the header, sticky topbar, sidebars, central content region, and footer consistent across public routes.
The shared header displays the portal name. The homepage content starts with the latest published news.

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
- page, layout, partial and pagination resolution;
- fallback to `main` when a selected child theme does not provide the requested view;
- rejection of empty, path-traversal, and separator-containing view names.

Public Blade views use `public_theme_view('partials.content.body')` for fragments and
`public_theme_view('pagination.simple')` for paginators. Use the same helper in child views so overrides resolve
consistently. Controllers use the application resolver directly.

## Styling contract

The public layout sets `data-public-theme` on the root HTML element. Vite builds the shared public stylesheet from
[`resources/css/app.css`](../resources/css/app.css). It loads the [base palette](../resources/css/themes/main.css),
additional theme overrides, [Tailwind aliases](../resources/css/public-tokens.css) and
[shared component styles](../resources/css/public-controls.css).

| Role | Shared styles and representative views |
| --- | --- |
| Actions and fields | `.laac-button` has primary, secondary, danger and text variants. `.laac-link` covers text links. Public text inputs, selects and textareas use `.laac-field`, with `.laac-field-label` and `.laac-field-error` for their labels and validation. See the [login form](../resources/views/livewire/public/auth/login-form.blade.php). |
| Navigation and layout | `.laac-panel`, `.laac-nav-link` and `.laac-nav-card` supply panel styles and current-page states across the [public layout](../resources/views/themes/main/layouts/app.blade.php). Language selection and logout have their own `.laac-menu` and `.laac-account-logout` styles. |
| Section titles | `.laac-section-label` sets the typography and accent for peer sections such as Game Account, My Houses, My House Bids and Guilds on [My Account](../resources/views/themes/main/pages/account/dashboard.blade.php). |
| Data and editorial content | `.laac-table-frame`, `.laac-table`, `.laac-pagination-control` and `.laac-rich-content` share heading, border and text tokens. See [Downloads](../resources/views/themes/main/partials/content/downloads.blade.php) and the [paginator](../resources/views/themes/main/pagination/simple.blade.php). |
| Feedback and badges | `.laac-feedback` uses info, success, warning and danger tones for messages. `.laac-badge` defines the shape for short labels. Badge variants for session state, game facts and categories have their own colors. |
| Overlays | `.laac-dialog` and `.laac-tooltip` have their own shadows. The [gallery viewer](../resources/views/components/gallery-viewer.blade.php) and form dialogs use the dialog backdrop token. Document previews use `.laac-dialog-dismiss` for their close button. |

`--laac-field-surface` controls the background of public fields, including fields in authenticated account forms.
The shared autofill rule restores that surface in browsers that apply their own autofill colors. It preserves
browser autocomplete and lets the browser handle colors in forced-colors mode.

Keep positioning, responsive layout and widths with the view that owns them. Use semantic Tailwind utilities such as
`bg-laac-surface` and `text-laac-muted` for one-off styling. Define raw colors in theme palettes and reference
the tokens by role from styles and views. Status roles have their own palette so theme accents can change
independently. Give distinct roles separate tokens even when their default values match. An error message, a
destructive action and a guild war label each own their colors. Keep the authenticator QR surface light for
contrast with the code. Public 403 and 404 pages define their own color variables inline so they render when
the theme layout or assets are unavailable. Filament loads its own stylesheet.

## Create a child theme

The [Slate theme](../resources/css/themes/slate.css) changes colors, type and radii. It inherits the public views from
`main`. To create another variant, follow these steps.

1. Copy `resources/views/themes/slate/README.md` into `resources/views/themes/<id>/`. The directory makes the theme
   available to the existing settings selector and tracks a theme that only overrides CSS.
2. Copy `resources/css/themes/slate.css` to `resources/css/themes/<id>.css`, change its `[data-public-theme="slate"]`
   selector to your theme ID and customize the tokens you want to override. Import the file after the base palette
   in `resources/css/app.css`.
3. Use `bin/build` in the Docker development environment or `npm run build` where frontend dependencies are installed.
   Select the theme in **System Settings → Portal & Content → Appearance** or set
   `PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=<id>` when using deployment configuration.
4. For structural changes, add only the necessary views under the child directory, such as `pages/home.blade.php`
   or `partials/header.blade.php`. Missing views inherit from `main`.

The [theme audit](theme-audit/README.md) preserves the public Blade inventory used to plan the migration.
