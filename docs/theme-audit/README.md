# Public theme audit

The first stage of 10.7 established the baseline and consolidation decisions for the public UI. The
[view inventory](views.md) lists the public Blade files and flags inline styles, dynamic class expressions and
references pinned to `themes.main`. The [class inventory](classes.md) groups class tokens by their visual or
structural role. It also lists repeated public control styles with links to their call sites. The consolidation
tables and implementation sequence record the baseline decisions. See [Theme system](../theme-system.md) for the
current contract and the follow-up scan below for the delivered changes.

## Scope and evidence

The inventory covers the public theme's pages, layouts, partials and pagination, public Livewire views and
components used by the portal. It uses Git's tracked paths and non-ignored local additions. The migration
scope is the public portal. Filament and admin-only views, stock scaffolding and framework recovery templates
lie outside this audit and implementation.

The [human challenge](../../resources/views/components/human-challenge.blade.php) and
[guild house premium status](../../resources/views/components/house/guild-premium-status.blade.php) enter the
inventory through their public callers. Theme their public renderings through public-scoped CSS. The scanner
omits the human challenge's `laac-admin-*` class alternatives.

The [public 403 and 404 pages](../../resources/views/errors/status.blade.php) use a lightweight status template.
Its standalone CSS lets the error render when the public layout or assets are unavailable.

The scan inventories literals in HTML class attributes, `:class` and `x-bind:class`, `@class`, attribute helpers
and class-like strings in Blade PHP blocks. The view index links to expressions that also need runtime review.
The measurements describe source occurrences. Rendered behavior can depend on configuration, authorization, locale,
screen size, PHP conditionals or Livewire state. A class signature groups decoration and control sizing for comparison.
It still needs a decision about the role of the control before consolidation.

From an application checkout, compare the inventories with its Blade sources using Git and Python 3:

```bash
python3 docs/theme-audit/scan.py --check
```

Both files record the same fingerprint of their pre-migration Blade sources at commit `7c4e2de`. The files
remain a baseline for reviewing stage two. Source-line links in the inventories refer to that revision.
`--check` compares against the checkout without writing files and reports differences after the views have
been migrated. Running the scanner without `--check` rewrites both inventories from the current checkout.

## Consolidation rule

Use the same visual primitive when controls have the same purpose. Small differences in radius, border opacity,
typography, focus ring or padding are candidates for consolidation. Keep a separate variant when the change conveys
meaning, supports a different interaction, or meets a specific responsive or density constraint. Spacing between
elements and placement stay with the layout that uses the primitive.

Keep the palette roles separate from domain meaning. A theme can change the brand accent and still convey info,
success, warning and danger consistently. State text, icons and accessible names carry meaning alongside color.

## Actions and links

| Consolidate | Source evidence | Implementation decision |
| --- | --- | --- |
| Filled form actions | [Reset password](../../resources/views/themes/main/pages/auth/reset-password.blade.php#L55), [support reply](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L264) and the repeated button signatures | Use one primary action for the main submit or confirmation, with consistent height, padding, radius, hover, focus and disabled/loading states. Reuse the current filled accent treatment in `main`. |
| Button-styled anchors | [Primary button](../../resources/views/components/forms/primary-button.blade.php), [primary link](../../resources/views/components/forms/primary-link.blade.php), [Downloads action](../../resources/views/themes/main/partials/content/downloads.blade.php#L50) | Both HTML elements use the same appearance primitives. Retain the native `href` or form action. Use a compact size when an action repeats per table row. |
| Secondary actions | [Cancel and confirm](../../resources/views/components/forms/confirmation-dialog.blade.php#L19), [apply and reset house filters](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L33), [remove guild image](../../resources/views/livewire/public/game-guild/guild-avatar-form.blade.php#L6) | Give Cancel, Close and Reset a secondary treatment. Give actions that remove data a danger treatment. Apply compact density and icon-only sizing where the layout requires them. |
| Text links | [Back](../../resources/views/themes/main/partials/content/back-link.blade.php#L5), [footer](../../resources/views/themes/main/partials/footer.blade.php#L5), [rich content](../../resources/css/app.css#L88) | Reuse link color and focus tokens. Keep inline content links identifiable and retain Back's validated target and scroll restoration hook. Navigation can use a separate active state. |

Start with primary, secondary, danger and text treatments. Use one size scale for standard, compact and icon-only
controls. A public component can share styling between buttons and links while forwarding `wire:*`, `aria-*`,
`data-*`, `type`, `disabled` and other native attributes.

## Fields and forms

| Consolidate | Source evidence | Implementation decision |
| --- | --- | --- |
| Text fields, selects and textareas | [Login](../../resources/views/livewire/public/auth/login-form.blade.php#L90), [character filters](../../resources/views/livewire/public/game-character/character-search.blade.php#L41), [support category and message](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L49), [war declaration](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L38) | Share field background, border, base height, padding, focus, invalid, placeholder and disabled states. Keep textarea rows and widths under the surrounding form's control. |
| Labels, descriptions and validation | [Profile form](../../resources/views/livewire/public/account/profile-form.blade.php#L50), [house bidding](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L28) | Share label, help and error styling. Keep each translated message, `wire:model`, input type, autocomplete and error association. Make keyboard focus visible even when the field is invalid. |
| Specialized inputs | [Searchable option picker](../../resources/views/components/forms/searchable-option-picker.blade.php), [image upload](../../resources/views/components/forms/image-upload.blade.php), [support attachments](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L196) | Use the same visual primitives for the picker trigger, native file button, drag-and-drop region and progress/error states. Preserve upload, filtering and keyboard behavior. |

## Layout, navigation and reading

| Consolidate | Source evidence | Implementation decision |
| --- | --- | --- |
| Panel chrome | [Main content](../../resources/views/themes/main/layouts/main-content.blade.php#L1), [Navigation](../../resources/views/themes/main/partials/left-sidebar.blade.php#L4), [Account/Server](../../resources/views/themes/main/partials/right-sidebar.blade.php#L1), [Gallery](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L1) | Share panel surface, border and radius. Retain density variants for the sidebar, main content and nested information. Keep sticky placement, responsive order and per-page spacing as layout. |
| Navigation and headings | [Topbar links](../../resources/views/themes/main/partials/topbar-links.blade.php#L1), [sidebar links](../../resources/views/themes/main/partials/navigation-links.blade.php#L1), [section heading](../../resources/views/themes/main/partials/content/section-header.blade.php), [main shell](../../resources/views/themes/main/layouts/app.blade.php#L29) | Share typography and interaction states for page and section headings, topbar, sidebar and footer. Keep mobile item sizes, menu hierarchy, audience visibility and localized destinations. |
| Editorial content and scrollbars | [Rich content styles](../../resources/css/app.css#L27), [scrollbar CSS](../../resources/css/theme-scrollbar.css) | Move hard-coded colors for headings, links, code, borders and table cells to public tokens. Scope scrollbar overrides to the public layout. |
| Thumbnails and media | [Gallery album](../../resources/views/themes/main/pages/gallery/album.blade.php#L20), [sidebar thumbnails](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L9), [gallery controls](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php) | Share thumbnail borders and hover/focus styles. Preserve image proportions, overlay arrows and keyboard interaction. |

## Data, feedback and overlays

| Consolidate | Source evidence | Implementation decision |
| --- | --- | --- |
| Tables and empty states | [Highscores](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L60), [recent deaths](../../resources/views/themes/main/partials/characters/death-history.blade.php#L24), [Downloads](../../resources/views/themes/main/partials/content/downloads.blade.php#L5), [CMS tables](../../resources/css/app.css#L111) | Share table surfaces, heading weight, dividers and cell density. Preserve semantic headers, numeric alignment, focusable CMS scrolling and the Downloads layout that stacks records below its container breakpoint. |
| Pagination | [HTTP paginator](../../resources/views/themes/main/pagination/simple.blade.php), [Livewire paginator](../../resources/views/themes/main/pagination/livewire.blade.php) | Share the visual styles for active, disabled and loading states. Keep URL links, Livewire actions and their scroll handling. |
| Status messages and badges | [Shared status message](../../resources/views/components/forms/status-message.blade.php), [guild feedback](../../resources/views/components/guild/feedback.blade.php), [announcements](../../resources/views/themes/main/partials/announcement.blade.php#L3), [Account badges](../../resources/views/themes/main/partials/right-sidebar.blade.php#L7) | Use a shared state palette for info, success, warning and danger. Use neutral treatments for metadata and identities such as Guest or a release version. Keep status copy, announcements' dismiss action and the existing alert/live-region semantics. |
| Dialogs and tooltips | [Confirmation dialog](../../resources/views/components/forms/confirmation-dialog.blade.php), [guild invite](../../resources/views/livewire/public/game-guild/guild-invitation-form.blade.php#L7), [house prerequisite tooltip](../../resources/views/components/house/rent-protection-tooltip.blade.php), [gallery viewer](../../resources/views/components/gallery-viewer.blade.php) | Share dialog surface, backdrop, focus treatment and action order. The gallery keeps its image-driven dimensions. Preserve Escape, close actions, focus return and Livewire state. Tooltips use the same palette and remain accessible by keyboard. |

## Theme loading and runtime dependencies

- The [public layout](../../resources/views/themes/main/layouts/app.blade.php#L29) loads common assets. Views
  include `themes.main` directly for some partials and paginators. Use the existing
  [view resolver](../../app/Infrastructure/Theme/BladeThemeViewResolver.php) for public override points.
  Keep an active theme's CSS when an individual view falls back to `main`.
- Resolve public assets from the theme selected in `themes.public.active`. Use the existing theme IDs and
  support child themes with optional Blade overrides. Build assets through the existing
  [Vite pipeline](../../vite.config.js) and preserve its [CSP nonce](../../app/Http/Middleware/AddContentSecurityPolicy.php#L38).
- Style changes should keep search results, upload controls, gallery and back-navigation behavior functional.
  For example, [bounded item lists](../../resources/js/bounded-item-list.js#L40) calculate a height at runtime.
  That height is layout state. Keep classes and attributes that scripts, CSS selectors, or tests use as hooks
  until the caller has been updated and verified.
- Keep public 403 and 404 pages renderable with standalone styles.

## Implementation sequence and acceptance

1. Record visual references for the current `main` on desktop and mobile. Start with login, Downloads, Highscores
   and Gallery. Add a support form and a house or guild action for authenticated interactive states.
2. Establish CSS tokens and common primitives. Apply them first to those representative screens and settle
   the variants before converting the remaining views. Use the inventories to review dynamic classes and
   pinned includes alongside literal utilities.
3. Migrate the public shell and content, then accounts and help, then game views and shared Livewire components.
   Use a token-only alternate theme to check that the whole portal follows the selection.
4. Verify Vite production builds, the System Settings selection, fallback views, content previews, contrast,
   tab focus, visible errors, loading/disabled actions, small-screen labels and overflow in both themes.

The second stage is ready for review when the alternate theme can restyle the audited public components without
copying their views. Validate common interactions in English, Polish and Brazilian Portuguese. Record any deliberate
visual exception against the view it affects and the reason it needs its own treatment.

## Follow-up scan

The follow-up reindexed the 176 existing public Blade files and checked repeated class groups in context.

| Repeated style | Consolidation |
| --- | --- |
| Field labels, validation errors and success messages | Use shared label, feedback and status classes. Keep message markup and local spacing at the call site. |
| Form dialogs and agreement previews | Share dialog spacing, header and title styles. Registration, account agreement acceptance and preferences use the same agreement preview component. |
| Section labels, outlined panels and scrollable table frames | Keep their public styles in the shared stylesheet. Keep page-level grid and spacing utilities in the views. |
| Support ticket category and status | Share the badge pair across the ticket list and both thread views. Keep the labels and their existing localization at the call site. |

Section labels and ticket reference numbers can use identical typography while serving distinct roles.
Heading text and the QR surface also keep separate color tokens.

The role review found similar coupling in navigation and session actions, links and dialog dismissal, feedback
and persistent badges, and shadows and dialog backdrops. These roles now have independent styles or color
tokens. For example, changing the error palette leaves the player death badge and the guild war aggressor
label on their own palettes.

The public field scan checked 102 text inputs, selects and textareas across 178 Blade files after the follow-up
components were added. Character creation, character deletion and the guild war opponent search now use the same
field surface and autofill treatment as other public forms. The account dashboard uses one section-title class
for Game Account, My Houses, My House Bids and Guilds.
