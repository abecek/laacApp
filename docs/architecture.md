# Architecture

This project is a Laravel modular monolith for an generic account maker and web portal. The codebase is organized by both layer and business context so that future modules can grow without moving business rules into UI classes or persistence models.

## Layers

`app/Domain` contains business rules, value objects, domain services, and domain contracts. Domain code should not depend on Livewire, Filament, controllers, Blade views, or concrete infrastructure adapters.

`app/Application` contains use cases, actions, DTOs, and application services. Application code coordinates domain behavior and calls infrastructure through explicit contracts when needed.

`app/Infrastructure` contains concrete adapters for databases, TFS/game DB integration, filesystem, mail, logging, theme resolving, and other external systems.

`app/Support` contains shared utilities that are not tied to a specific business context and do not contain business workflows.

## Contexts

The main implemented contexts are Account/Auth, Admin, Consent, Content, Support, Theme, and Logging. They contain
application actions, DTOs, domain rules/contracts, infrastructure adapters, Eloquent persistence models, public
Livewire components, thin controllers, and protected Filament resources according to the layer boundaries above.

Character, Guild, House, Server, Configuration, and GameDatabase remain structural placeholders for later milestones.
News and Changelog currently share the Content read model and public application services rather than having separate
business workflows in their placeholder context directories.

## Local HTTPS Boundary

The Docker development origin is `https://laac.test`. Nginx terminates TLS, redirects port 80 to the canonical HTTPS
origin, and forwards the secure request state to PHP-FPM. A one-shot Compose tool owns local CA and leaf-certificate
generation; `bin/up` invokes it before starting long-running services. Generated keys stay in the ignored
`.docker/local-tls/` directory. Only the public CA and combined trust bundle are mounted into application tooling, while
Nginx receives the leaf key needed for TLS termination. Containers resolve `laac.test` through a Docker network alias;
the Windows browser relies on the documented manual hosts entry. Interactive WSL startup requires an explicit choice
before importing the public CA into the Windows Current User trust store; skipping that choice is persisted locally,
and non-interactive startup never changes host trust.

## UI And HTTP Rules

Livewire is the public UI layer. Livewire components should validate UI input, call application use cases, and render state. They must not contain business workflows.

Filament is the admin UI layer only. Filament resources, pages, and actions should delegate to application services. Application and domain code must not depend on Filament.

Controllers are thin HTTP entry points. They may translate HTTP requests into application DTOs or call actions, but they should not contain business rules.

Blade views are rendering templates only. Do not hide business decisions in views.

Eloquent models are persistence models. They may contain relationships, casts, scopes, and simple accessors, but not complex account, character, guild, logging, or synchronization workflows.

## Admin UI Foundation

Filament is the admin UI layer only. The Milestone 6.0 panel uses the separate `admin` guard and `admin_users`
provider, with the path resolved from `ADMIN_PANEL_PATH`. The admin dashboard lives at
`/{ADMIN_PANEL_PATH}/dashboard`; the panel root is left to Filament's native redirect behavior.

Admin ACL is custom app-database state under `admin_roles`, `admin_permissions`, and their pivot tables. Implemented
Filament resources manage admin users, roles, read-only permissions, public-user moderation, support tickets, localized
News/Changelog content, content categories, and SEO metadata/catalog administration. Their mutating actions delegate to
application services instead of holding domain workflows in Filament classes. The Agreements resource manages
localized rich-text drafts and immutable published versions through the Consent application layer; it shares the CMS
editor/rendering/media primitives without moving acceptance ownership into Content. Settings and game-database resources
remain deferred. See `docs/admin.md` and `docs/content.md` for the current panel, ACL, and CMS administration.

## Public Controller Structure

Public controllers live under `app/Http/Controllers/Public` and should be grouped by feature area once a context has more than a trivial number of entry points. This keeps routing readable without changing public URLs or route names.

The current public controller groups are:

- `Public/Abstracts` for shared abstract controller base classes such as `PublicThemeController`.
- `Public/Account` for authenticated account dashboard and account management entry points.
- `Public/Auth` for login, logout, registration, email verification, and guest password flows.
- `Public/Content` for homepage, news, changelog, and CMS Page entry points.
- `Public/Server` for public server pages such as server rules, future highscores, characters, guilds, and server info.
- `Public/Support` for the public support form, tokenized guest/security threads, and protected attachment previews.

When moving or adding a controller, keep the file path, PHP namespace, and `routes/web.php` import aligned. Routes may remain thin and named exactly as before while pointing at the new namespaced class.

Authenticated email changes follow the same thin-boundary rule: Livewire creates a pending request through the Auth
application service, tokenized controllers only render on GET and delegate mutations on POST, and the app database
stores token hashes rather than raw URL tokens. A separate old-mailbox security token can cancel a pending request or
open an isolated external support report after confirmation. Recovery-key email recovery uses the same request and
confirmation pipeline with `method = recovery_key`; the recovery key authorizes the request but never changes the
identity before the new mailbox confirms it.

## PHPDoc Convention

Native PHP parameter types and return types are required whenever possible. PHPDoc should complement those native types instead of repeating them.

Every non-trivial public, protected, and private method should have a short PHPDoc summary explaining why the method exists or what rule it protects. Useful PHPDoc may describe intent, validation rules, side effects, assumptions, failure modes, or architectural boundaries.

Simple getters and setters may omit PHPDoc when their purpose is completely obvious from the method name and signature. Middleware, services, actions, DTOs, value objects, adapters, and domain/application classes should generally include useful method summaries because those classes define the conventions future work will follow.

Eloquent models should include class-level `@property` annotations for persisted attributes that are read through model properties. This keeps IDEs and static tooling away from "property accessed via magic method" warnings and makes casts/nullability explicit. Keep these annotations in sync when adding columns, casts, or nullable fields.

Example:

```php
/**
 * @property int $id
 * @property int $user_id
 * @property string $old_email
 * @property string $new_email
 * @property string $report_token_hash
 * @property Carbon $changed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $support_ticket_id
 * @property Carbon|null $reported_at
 */
```

## Documentation Maintenance

Every major milestone must end with a documentation review against the implemented code. The review should update
affected Markdown files before the milestone is considered closed.

At minimum, review the relevant context docs under `docs/`, `README.md` when setup or operational commands changed, and
`AGENTS.md` when project working rules changed. Remove stale "future milestone" language for delivered features, and
document newly introduced routes, commands, environment variables, permissions, activity events, scheduler entries,
storage paths, and operational logs.

## Database Connections

The `app` connection is the default Laravel application database. Laravel migrations manage this database only.

The `game` connection points to the TFS database. Game database access must always use the configured `game` connection and must never hardcode credentials.

Future game database checks and upgrades should use dedicated commands and patch directories such as `database/game/schema`, `database/game/patches`, and `database/game/seeds`. Normal Laravel migrations must not silently alter the game database.

## Correlation ID Foundation

Every HTTP request receives a `correlationId` through `AssignCorrelationId` middleware. If a valid `X-Correlation-Id` header is provided, it is reused. Otherwise, a new ULID is generated. The value is available during the request through `CorrelationContext` and returned in the `X-Correlation-Id` response header.

The implemented account, admin, and support-operation loggers use this correlation foundation. It does not yet cover
the full planned set of game-facing domain channels, queue-job correlation propagation, or database-backed log profiles.

## Logging Architecture

Implemented operational logging uses dedicated abstractions and channels for account activity, admin activity, and
support operations. Shared prefix formatting belongs to `DomainActivityLogger`; application workflows should not
scatter direct `Log` facade calls. Future game-facing contexts should extend the same pattern with channels such as
players, guilds, game database, mail, security, and scheduler logs.

Log entries must include process ID and correlation ID, mask secrets, and avoid passwords, hashes, tokens, API keys, database credentials, and session identifiers.

## Theme System

The public theme system uses the `main` theme and a Blade view resolver. Theme resolving belongs in Infrastructure
behind a Domain contract, while public controllers and UI entry points use the Application service instead of
hardcoding theme view names.

The active public theme currently comes from configuration and defaults to `main`. Future child themes should fall back to `main` when they do not provide a requested page, layout, or partial. See `docs/theme-system.md` for the current structure and intentionally deferred work.

## Public i18n Routing

Milestone 9.0 implements locale-aware public routes and the sticky-topbar language switcher. Initial languages are:

Initial target languages:

- `en`
- `pl`
- `br`

The configured default locale keeps clean, unprefixed URLs. English is the initial default, but the default remains
configurable. With default `en`:

```text
/server-rules
/news
/account
```

Non-default locales use a URL prefix:

```text
/pl/server-rules
/pl/news
/pl/account
/br/server-rules
```

If the configured default changes to `pl`, Polish moves to prefixless URLs and English becomes prefixed, for example
`/en/server-rules`. The project URL key `br` maps to the standards-based HTML language value `pt-BR`.

Runtime configuration:

```dotenv
PUBLIC_LOCALES=en,pl,br
PUBLIC_DEFAULT_LOCALE=en
PUBLIC_FALLBACK_LOCALE=en
PUBLIC_LOCALE_COOKIE=laac_locale
PUBLIC_LOCALE_COOKIE_DAYS=365
```

`PublicLocaleRegistry` validates enabled/default/fallback settings. Route registration creates one unprefixed group with
the established public route names and one prefixed group with internal `localized.*` names. `public_route()` delegates
to `PublicLocalizedUrlGenerator`, preserving existing positional route parameters while generating the correct group
for the active locale. `SetPublicLocale` runs before authentication and model binding, sets Laravel's locale, removes the
technical locale parameter before controller dispatch, and is persisted for public Livewire updates.

URL locale is authoritative. A prefixed URL refreshes the encrypted, HTTP-only, SameSite `Lax` preference cookie. A
prefixed default locale permanently redirects to the equivalent unprefixed canonical URL while preserving the supported
`page` query parameter.

For indexable public content and informational `GET`/`HEAD` pages, a non-default locale cookie redirects an unprefixed
URL to its prefixed equivalent. For example, `laac_locale=br` redirects `GET /server-rules` to `/br/server-rules`.

Automatic cookie redirects do not apply to login, registration, account pages, support/security/recovery links, POST
requests, Livewire endpoints, or admin routes. Those public pages remain available under explicit locale prefixes. The
switcher posts a CSRF-protected locale choice and a server-generated local target; unsafe, external, or locale-mismatched
targets fall back to the selected locale's homepage.

Public URLs use a deliberate hybrid policy. Framework-owned route segments are stable English identifiers in every
locale, while editor-owned CMS slugs are translated:

```text
/login                         /pl/login
/account                       /br/account
/news/welcome-to-laac          /pl/news/witamy-w-laac
```

This keeps authentication, account, support, and recovery routes predictable for controllers, emails, tests, and
operational documentation without forcing CMS titles into English URLs. The switcher and public URL generator enforce:

- switching to the configured default locale removes the locale prefix;
- switching to a configured non-default locale adds the locale prefix;
- admin routes remain outside public locale prefixes;
- system-route parameters are preserved;
- a News or Changelog detail replaces its slug with the real target-locale translation slug;
- a detail URL carrying another locale's slug permanently redirects to the active locale's canonical slug;
- only the stable `page` query parameter is carried between languages.

The indexing policy is fail-closed: a public route is indexable only when explicitly listed in
`public-localization.indexable_routes`. The current allowlist contains Home, Server Rules, News archive/detail, and
Changelog archive/detail. All other public pages emit `noindex, nofollow` and omit canonical/`hreflang` metadata,
including:

- authentication and registration (`/login`, `/register`, password reset, email verification and confirmation);
- recovery-key and email-change links, reports, and token actions;
- the complete `/account` area, including agreements, preferences, recovery reports, support, and attachment previews;
- public support forms, guest threads, tokenized thread links, and attachment previews.

POST endpoints are not documents for indexing. Admin, health, framework, and Livewire routes remain outside this public
SEO policy. When adding a public route, it must remain at the safe `noindex` default unless it is intentionally a durable
SEO destination; an indexable system route must also be registered in `SeoPageSeeder` and covered by localization/SEO
tests.

The public layout renders canonical plus real `hreflang` alternatives for indexable routes, including `x-default`.
When translated CMS copy is unavailable, displayed fallback copy points its canonical URL to the resolved translation,
emits `noindex, follow`, and does not invent an alternate or sitemap URL for the missing locale. A CMS translation marked
non-indexable follows the same `noindex, follow` rule. Shared theme navigation and the public account dashboard use
English source strings as translation keys in `lang/en.json`, `lang/pl.json`, and `lang/br.json`; other feature-specific
UI and database content may still use fallback copy until their owning milestones add translations.

The Content context stores language-independent `content_entries` separately from entry/category translations. Public
reads resolve the requested locale, persisted base locale, and configured fallback in that order while retaining the
difference between real translations and displayed fallback copy. `SeoPageCatalog` aggregates seeded system routes,
manually registered existing paths, and published/indexable content translations into canonical URL records with
alternates and update timestamps. The read-only SEO Catalog admin page and `seo:sitemap:generate` consume this same
contract. Sitemap publication uses a temporary file in `public/` followed by an atomic rename, so an incomplete or
invalid run cannot replace the previous `public/sitemap.xml`. Generated URLs must share the configured `APP_URL`
origin; duplicate canonicals are collapsed and the single-file URL/size limits fail closed pending a future sitemap
index implementation. Laravel Scheduler runs the command in a non-overlapping task with an environment-configurable
nightly cron expression.

Filament Content Entries, CMS Pages, Content Categories, Navigation, Announcements, Media Library, Media Albums, and SEO
Pages remain UI adapters. Their writes delegate to
application editors that own granular admin authorization, validation, application-database transactions, rich-HTML
sanitization, publication policy, soft deletion/restoration, and safe semantic audit events. Public HTML goes through a
shared renderer. Content HTML stores immutable Media Library UUIDs. Asset and variant records store their current disk
and path separately, and delivery URLs are regenerated through the recorded Laravel Filesystem adapter. This permits
future storage relocation without rewriting documents. An aggregate usage-source contract lets future editorial domains
participate in deletion protection without coupling the library to a fixed consumer list. Legacy managed paths remain
supported during the transition. Milestone 9.4.1 keeps Filament routing out of that application contract: a Media
Library presentation adapter maps known usage source IDs to permission-aware resource edit URLs, while unknown or
unauthorized usages remain visible without links. The asset details view reads the same catalog used by deletion
protection and displays the original, generated variants, storage metadata, and the complete reference set. Temporary
signed previews require the admin guard and the scope-specific `content.view` or `content.pages.view` permission, use the
public theme, and are always excluded from indexing.

Media Albums are storage-independent organizational metadata backed by a many-to-many pivot. `MediaAlbumEditor` owns
album lifecycle and membership changes, including idempotent bulk operations, permission enforcement, transactions,
and compact semantic audit. Cascading an album removes pivot records only; deleting or purging an asset may cascade its
memberships without affecting other album contents. **Unfiled** is a query scope for missing relationships, not a
persistent album. Album membership does not participate in media usage discovery or deletion protection because it is
organization rather than published content usage.

The visual media picker is a reusable Filament field backed by `MediaAssetPickerCatalog`. Search terms, album scope,
and page number are sent to small renderless server calls; only 48 read-only tile records enter the browser at once,
instead of nesting the complete Media Library inside RichEditor state. The persisted field value remains the stable
asset UUID. A selected-asset lookup is independent from the paginated query, while tile URLs are emitted only when a
thumbnail variant exists. Upload remains a separate `StoreMediaAsset` write path and therefore keeps validation,
storage abstraction, album assignment, permission checks, audit, and failure logging centralized.

Seeded system-route identity remains code-owned even when admins edit its localized SEO copy. System SEO activation and
indexability combine with the configured route allowlist to control public robots, canonical links, language alternates,
and SEO Catalog eligibility without removing the underlying route.

CMS Pages reuse `content_entries` with `ContentType::Page` but have a scoped editor that forbids categories, prevents
the post editor from accepting Page records, and selects the dedicated `content.pages.*` permission family. Public
routes use `/pages/{slug}` and `/{locale}/pages/{slug}`. Navigation
regions/items/translations and announcements/translations are separate Content persistence models. Their public readers
resolve visibility and URL rules before Blade, so templates only render prepared data. Navigation caching is split by
locale and guest/authenticated audience and invalidated by editor writes, reordering, CMS Page changes, and scheduled
Page publication events. Announcement time windows are read directly and require no scheduler transition.

The homepage featured-news adapter derives a bounded preview from complete sanitized Body blocks. Full Body markup and
its below-preview media enter the response only after an explicit Livewire expansion. Excerpt remains plain persistence
for list summaries and SEO fallback; the preview layer does not mutate or duplicate stored editorial content.

Filament/admin routes, activation links, health checks, and framework endpoints stay outside public locale prefixes.
Public locale cookies do not set the admin panel language. Future admin localization remains account-preference based
and keeps stable admin URLs, as documented in `docs/admin.md`.

## Configuration

The Configuration context will manage non-secret application settings in the `app` database in a later milestone. Credentials, SMTP passwords, database passwords, API keys, and other secrets must remain in environment variables and must not be moved into the database or admin UI.

## Human Challenge Boundary

Public and admin anti-bot checks use a provider-neutral Security boundary. Form code supplies only a token and a typed purpose to
`VerifyHumanChallenge`; infrastructure owns vendor communication. The current Turnstile adapter validates Cloudflare's
result, action, and hostname server-side. `disabled` is an explicit bypass and renders no UI. `captcha` reserves a future
adapter and currently renders inactive placeholders only. Provider secrets remain environment-only, and operational
logs must never contain challenge tokens or secrets. See `docs/human-challenge.md`.
