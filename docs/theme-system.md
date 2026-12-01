# Theme System

The public theme system resolves Blade pages, layouts, partials and pagination through an application resolver.
The active theme supplies visual tokens to the public layout, including when a view is inherited from `main`.

## Choose a theme

The active theme defaults to `main` and is configured through:

```dotenv
PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=main
```

The **Public theme** field under **System Settings → Portal & Content → Appearance** offers the installed theme
directories. Select **Main** or **Harbor**. A saved database override takes precedence over `.env`.
See [Application settings](settings.md).

**Header title** under **System Settings → Portal & Content → Appearance** changes the public header in both
themes on save. When the setting is empty, the header uses `VITE_APP_NAME`, then `APP_NAME`.
The **Application name** and **Vite application name** fields store deployment drafts. Refresh the Laravel
configuration cache after applying either deployment value to the environment.

Under **System Settings → Portal & Content → Appearance**, **Header banner** opens the Media Library picker.
Save the selected image to use it as the header background for every public theme. The header scales to the
image's aspect ratio and grows when the title or controls need more room. Clearing the selection restores the
active theme's bundled artwork ([Main](../resources/images/main/branding.webp),
[Harbor](../resources/images/harbor/branding.webp)). A theme that overrides the header can include
`x-public.theme-banner` to display the shared image.
Settings and CSV store the image UUID under the existing `PORTAL_CONTENT_APPEARANCE_MAIN_LOGO` key. When
importing into another installation, the asset must already exist in its Media Library. A selected image is
protected from deletion.

**Show header title** controls the visible portal name in all public headers. The name
remains available to assistive technology where it serves as the page heading.

**Page background** selects a Media Library image for the public page behind the layout. It uses the active theme's
positioning, sizing and fade. Clearing the selection restores the active theme's default. A selected background
is protected from deletion.

## Preview themes by URL

Enable **Theme preview URLs** under **System Settings → Portal & Content → Appearance**. With the toggle off,
theme-prefixed URLs return 404. See how different themes render the same content by opening `/main/news`
and `/harbor/news` in separate tabs. Plain URLs such as `/news` use **Public theme**. The language
follows the theme, as in `/harbor/pl/news`, and generated navigation and forms keep that prefix.

Installed themes get a preview prefix from their directory name. Choose a name distinct from public
language codes and existing route prefixes. Preview pages are accessible to visitors, use the same
accounts, permissions and data, and are excluded from indexing. Operational endpoints such as the admin
panel, API and direct media remain on their regular URLs.

## Shared public views

Main supplies the public pages for:

- homepage, news, and changelog;
- registration, login, email verification, password reset, and recovery-key email change;
- account dashboard, profile, password, security, agreements, and agreement preferences;
- authenticated and tokenized support threads;
- server rules, CMS pages, downloads and gallery;
- the public characters, guilds, wars and houses catalogues.

The public document component owns the HTML language, metadata, Vite assets and Livewire scripts. Both themes use
the same public routes, Livewire actions and editorial content. The homepage starts with the latest published news.

### Main

Main shows the configured top bar and left navigation. Its desktop layout uses 15.3425rem and 16.245rem side
columns, with the remaining width available for content. Mobile uses one content column and a collapsible menu.
The [valley illustration](../resources/images/main/background.webp) fades into the dark page background.

### Harbor

Harbor places the logo, server status and language controls in one dark blue masthead. The interface uses Source
Sans 3, and the logo uses Georgia. A sticky top bar is the public navigation. On desktop, the main content and
gallery preview use the wide column. Account, Server and operator-configured
panels occupy the right column. On smaller screens the top bar opens a menu with those same links and account
actions, and the content uses one column. The [port illustration](../resources/images/harbor/background.webp)
fades into the navy page background. See the [desktop concept](theme-concepts/harbor-desktop.png).

The top bar uses the configured navigation order and content visibility rules. Harbor displays the first visible
Topbar link, the Left sidebar sections and any ungrouped Left sidebar links, then the rest of the Topbar links and
configured Footer links. A section appears when it has a visible link. Existing link parents retain their own link
inside the dropdown. Desktop dropdowns respond to mouse hover, click and keyboard activation. Escape closes an
open dropdown and returns focus to its trigger if focus was inside. On touchscreens groups expand by tapping.

On the homepage, the gallery preview uses published albums from the Media Albums admin resource. If it is enabled and
there are no published photos available, Harbor displays the bundled illustration and the existing empty message.
Otherwise it shows the published album with the shared carousel and viewer. The same decorative illustration may
appear beside the collapsed featured news article when it is not shown in the gallery empty state.

Shared Back links keep the server-validated local destination and perform normal navigation, so authentication is
checked again. `resources/js/public-back-scroll.js` restores the visited destination's scroll position, including its
exact filters and page, after clicking Back. Positions stay in tab-local session storage for up to 30 minutes
(at most 30 URLs). Missing/disabled storage falls back to ordinary navigation; native browser Back restoration is
not overridden. The link does not bypass access checks with `history.back()`.

The public header contains the `en`/`pl`/`br` locale switcher. It posts a CSRF-protected language choice,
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
- fallback to `main` when the selected theme is unavailable or lacks the requested view;
- rejection of empty, path-traversal, and separator-containing view names.

Public Blade views use `public_theme_view('partials.content.body')` for fragments and
`public_theme_view('pagination.simple')` for paginators. Use the same helper in child views so overrides resolve
consistently. Controllers use the application resolver directly.

## Styling contract

The public layout sets `data-public-theme` on the root HTML element. Vite builds the shared public stylesheet from
[`resources/css/app.css`](../resources/css/app.css). It loads the [base palette](../resources/css/themes/main.css),
the [Harbor palette and layout styles](../resources/css/themes/harbor.css), [Tailwind aliases](../resources/css/public-tokens.css) and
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

1. Add a directory under `resources/views/themes/<id>/`. The theme selector discovers installed directories.
2. Add a palette in `resources/css/themes/<id>.css` with selector `[data-public-theme="<id>"]`. Import it after the
   base palette in `resources/css/app.css`.
3. Place custom layouts and partials in the child directory, using Harbor as an example. The main theme supplies
   views absent from the child.
4. Use `bin/build` in Docker or `npm run build` with the frontend dependencies installed. Select the theme in
   System Settings or use `PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME=<id>` in deployment configuration.

The [theme audit](theme-audit/README.md) preserves the public Blade inventory used to plan the migration.
