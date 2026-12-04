# Architecture

LAAC is a Laravel modular monolith for a generic account maker and web portal. The codebase is organized by both layer
and business context so future modules can grow without moving business rules into UI classes or persistence models.

Use this guide to decide where a change belongs. [Project instructions](../AGENTS.md) define the working rules for
contributors and agents. Feature behavior lives in the [per-area documentation](../README.md#documentation).

## Finding a workflow with Graphify

The [Graphify report](../graphify-out/GRAPH_REPORT.md) gives an overview of related parts of the codebase and records
the revision used to build the graph. The report is tracked in Git. The searchable index (`graphify-out/graph.json`)
is generated locally.

When tracing a workflow across modules, start with a scoped query from the repository root. For example, to find
entry points and related tests for payment reconciliation, run:

```bash
graphify query "ReconcilePointPayment"
```

Follow the relevant results into the current source, tests and feature guide. Both the report and the index are
snapshots, and local edits can make them stale even at the same commit. If Graphify is unavailable or a result is
missing, a targeted search such as `rg -n 'ReconcilePointPayment' app tests` works without rebuilding the graph.

## Layer Map

```mermaid
flowchart TD
    subgraph UI["UI / HTTP adapters"]
        LW["app/Livewire<br/>public UI"]
        FIL["app/Filament<br/>admin UI"]
        HTTP["app/Http<br/>thin controllers, middleware"]
        CON["app/Console<br/>commands, scheduler"]
    end

    APP["app/Application<br/>use cases, actions, DTOs, application services"]
    DOM["app/Domain<br/>enums, contracts, policies"]
    INF["app/Infrastructure<br/>adapters for external systems"]
    MOD["app/Models<br/>Eloquent persistence"]
    SUP["app/Support<br/>context-neutral utilities"]

    LW --> APP
    FIL --> APP
    HTTP --> APP
    CON --> APP
    APP --> DOM
    APP --> INF
    APP --> MOD
    INF --> DOM
    INF --> MOD
    APP --> SUP
    INF --> SUP
```

Arrows are the only permitted dependency directions. Notably, `app/Domain` depends on nothing in this diagram, and
nothing in `app/Application`, `app/Domain`, or `app/Infrastructure` may depend on Livewire or Filament.

## Layers

`app/Domain` holds context-level enums, domain contracts (interfaces), and the few pure policies that encode a rule
independently of orchestration. Domain code must not depend on Livewire, Filament, controllers, Blade views, or
concrete infrastructure adapters.

`app/Application` holds use cases, actions, DTOs, and application services. It coordinates domain behavior, calls
infrastructure through explicit contracts, and is where the bulk of business logic currently lives. See
[Where Logic Actually Lives](#where-logic-actually-lives) for the honest current distribution and its trade-off.

`app/Infrastructure` holds concrete adapters for external systems: TFS/game database access, human-challenge
providers, theme resolving, and similar integrations.

`app/Models` holds Eloquent persistence models. They sit beside the layers rather than inside `app/Infrastructure`.
This is a deliberate, pragmatic Laravel choice: factories, migrations, Filament resources, and framework conventions
all expect models under `App\Models`. The consequence is that a context is split across two trees — for example
`app/Models/Support` for persistence and `app/Application/Support` for behavior. Keep the subdirectory names aligned so
the pairing stays obvious.

`app/Support` holds shared utilities that are not tied to a business context and contain no business workflow, such as
the correlation context and global helpers.

## Contexts

| Context           | State                | Where its code lives                                        |
| ----------------- | -------------------- | ----------------------------------------------------------- |
| Account / Auth    | implemented          | `Application/{Account,Auth}`, `Domain/{Account,Auth}`, `Models/Auth` |
| Admin             | implemented          | `Application/Admin`, `Domain/Auth`, `Filament`              |
| Consent           | implemented          | `Application/Consent`, `Domain/Consent`, `Models/Consent`    |
| Content           | implemented          | `Application/Content`, `Domain/Content`, `Models/Content`    |
| Support           | implemented          | `Application/Support`, `Domain/Support`, `Models/Support`    |
| Security          | implemented          | `Application/Security`, `Domain/Security`, `Infrastructure/Security` |
| Localization      | implemented          | `Application/Localization`                                  |
| Logging           | implemented          | `Application/Logging`, per-context loggers                   |
| Theme             | implemented          | `Application/Theme`, `Domain/Theme`, `Infrastructure/Theme`  |
| GameAccount       | implemented          | `Application/GameAccount`, `Domain/GameAccount`, `Models/GameAccount` |
| GameCharacter     | implemented          | `Application/GameCharacter`, public controllers/Livewire, `Models/GameDriver/GameCharacter` |
| GameGuild         | implemented          | `Application/GameGuild`, `Domain/GameGuild`, `Models/GameGuild`, profile adapters |
| GameHouse         | implemented          | `Application/GameHouse`, `Domain/GameHouse`, `Models/GameHouse` |
| GameBan           | implemented          | `Application/GameBan`, `Domain/GameBan`, `Models/GameBan` |
| GameBridge        | implemented          | `Application/GameBridge`, `Domain/GameBridge`, `Models/GameBridge` |
| Downloads         | implemented          | `Application/Downloads`, `Domain/Downloads`, `Models/Downloads` |
| ItemShop          | implemented          | `Application/ItemShop`, `Domain/ItemShop`, `Models/ItemShop`, `Application/GameDelivery` |
| Settings          | implemented          | `Application/Settings`, `Infrastructure/Settings` |
| GameDatabase      | transport implemented| `Application/GameDatabase`, `Domain/GameDatabase`, `Infrastructure/GameDatabase` |
| GameDriver        | core implemented     | `Application/GameDriver`, `Domain/GameDriver`, `Infrastructure/GameDriver` |

News and Changelog share the Content read model and publication rules. Game server status belongs to GameDriver,
which defines the probe contract and exposes the result to the application.

**GameAccount** coordinates engine-neutral account links, operation journals, runtime provisioning, credential changes,
and reconciliation. Core owns contracts and orchestration; Composer driver packages own schema-specific hashes and SQL.
See [Game account integration](game-account-integration.md).

**GameCharacter** groups account actions under `Creation`, `Deletion`, `Naming` and `Images`.
Public character lookup lives in `Profiles`, with separate readers for `Online`, `Highscores` and `Deaths`.
The admin character list and operation history live in `Admin`. Kick, teleport and access holds
live in `Moderation` so the admin panel and bridge workers use the same workflows.

**GameGuild** separates `Recruitment` (applications, invitations and admission), `Membership` (changes to
existing members) and `Lifecycle` (leadership succession and dissolution). War operations and queries
live in `War`, while admin lists, recruitment rejection and forced rename live in `Admin`.
Both contexts keep presentation labels in `ViewModels` and Filament components under `app/Filament`.

## Where Logic Actually Lives

Most behavior lives in `app/Application`, which coordinates validation, persistence, side effects, and configuration.
`app/Domain` contains enums, contracts, game-account request/result data, and policies such as content publication
rules. Eloquent models live separately under `app/Models`; external-system adapters live in `app/Infrastructure`.
File counts change with each feature and are not an architectural contract.

This is a conscious trade-off rather than an accident: for an account maker whose rules are mostly configuration
thresholds and workflow ordering, a rich domain model would add indirection without adding safety, and the current
shape stays directly testable. The cost is that `app/Application` is the layer that grows, and some classes there have
grown past a comfortable size.

The working rule follows from that, and is stated normatively in [AGENTS.md](../AGENTS.md):

- put enums, contracts, and rules that are pure functions of their input in `app/Domain`;
- put orchestration, validation, persistence coordination, and side effects in `app/Application`;
- create `app/Domain` or `app/Infrastructure` context directories when there is a domain type or adapter to put there.

When an application class exceeds roughly 300 lines or mixes several rules, prefer extracting a policy or value object
into `app/Domain` over adding another private method.

## UI and HTTP Boundaries

Livewire is the public UI layer. Components validate UI input, call application use cases, and render state. They must
not contain business workflows.

Filament is the admin UI layer only. Resources, pages, and actions delegate to application services. Every resource
gates access through `AdminPermissionChecker` and an `AdminPermissionKey`; no resource may rely on panel access alone.

Controllers are thin HTTP entry points. They may translate requests into application DTOs or call actions, but hold no
business rules. Email and token links never mutate state on `GET`: tokenized controllers render on `GET` and delegate
mutations on `POST`.

Blade views render prepared data. Do not hide business decisions in views. Public content HTML passes through the
shared renderer described in [Content](content.md#body-formats).

Keep presentation-only ViewModels and label helpers in the owning context's `ViewModels` namespace. For example,
the Item Shop prepares payment labels in [PointPaymentPresentation](../app/Application/ItemShop/ViewModels/PointPaymentPresentation.php).
ViewModels format data already supplied by the caller. Queries, authorization, monetary calculations, transactions
and side effects belong to the underlying workflows.

Eloquent models carry relationships, casts, scopes, simple accessors, and class-level `@property` annotations — not
account, character, guild, logging, or synchronization workflows.

CMS and admin writes follow the same rule: Filament Content Entries, CMS Pages, Content Categories, Navigation,
Announcements, Media Library, Media Albums, and SEO Pages are UI adapters whose writes delegate to application editors
that own granular authorization, validation, database transactions, rich-HTML sanitization, publication policy, soft
deletion, and audit events. Details are in [Content](content.md).

### Public Controller Groups

Public controllers live under `app/Http/Controllers/Public`, grouped by feature area:

- `Public/Abstracts` — shared abstract bases such as `PublicThemeController`;
- `Public/Account` — authenticated dashboard and account management;
- `Public/Auth` — login, logout, registration, verification, password and email-change flows;
- `Public/Content` — homepage, news, changelog, CMS pages;
- `Public/GameCharacter` — character search, profiles, and highscores backed by the local read model;
- `Public/Server` — public server pages such as server rules;
- `Public/Support` — public support form, tokenized guest/security threads, attachment previews.

When moving or adding a controller, keep the file path, PHP namespace, and `routes/web.php` import aligned. Route names
stay stable even when the class moves.

## Database Boundary

Three logical connections, never confused:

- `app` — the default Laravel application database. Laravel migrations manage **only** this connection.
- `game` — a read-only engine connection used by schema inspection, lookup, and read synchronization.
- `game_runtime` — the same engine endpoint with separate, narrowly scoped credentials for explicit account writes.

The `game` connection supports direct access or a persistent SSH forward. SSH process supervision and key handling
remain infrastructure concerns; application use cases see only the configured Laravel connection and safe transport
probes. See [Game database transport](game-database-transport.md).

The separate `GameDriver` context owns the engine-neutral API, registry, canonical DTOs, capability validation, and
synchronization orchestration. Composer driver packages own schema-specific SQL, password compatibility, and mapping.
LAAC links, projections, operation journals, and checkpoint publication remain core responsibilities. See
[Game driver architecture](game-driver-architecture.md) and [Game account integration](game-account-integration.md).

Future game database upgrades belong in dedicated commands and patch directories such as
`database/game/schema`, `database/game/patches`, and `database/game/seeds`. Normal Laravel migrations must not silently
alter the game database. See [Database connections](database-connections.md).

## Cross-Cutting Foundations

**Correlation.** Every HTTP request carries a `correlationId` via `AssignCorrelationId`, available through
`CorrelationContext` and returned as `X-Correlation-Id`. It is not the OS process ID; both appear in log prefixes. See
[Logging](logging.md).

**Logging.** Operational logging uses `DomainActivityLogger` plus per-context channels. Application workflows must not
scatter direct `Log` facade calls. See [Logging](logging.md).

**Security.** Token hashing, rate limiting, upload handling, and the provider-neutral human-challenge boundary are
described in [Security](security.md).

**Localization.** Locale-aware public routing, the fail-closed indexing allowlist, and canonical/`hreflang` rules are
described in [Internationalization](i18n.md).

**Theme.** Public pages, layouts, partials and pagination resolve through `ThemeViewResolverInterface` and an
infrastructure adapter. The active theme applies its design tokens to the shared public stylesheet. Missing views
inherit from `main`. Share CSS classes and design tokens when elements serve the same purpose and should change
together. Give independent roles separate tokens even when their colors match. Keep local layout and spacing in
Blade utilities. See the [public styling contract](theme-system.md#styling-contract).

**Configuration.** Runtime settings use a database override, an explicit `.env` value, then the LAAC default.
Supported secrets such as SMTP credentials and the Turnstile secret are encrypted when stored in the database.
Deployment-only settings such as database credentials use the active environment configuration. System Settings
can save drafts for the operator to apply during deployment. See [Application settings](settings.md).

**Local HTTPS.** The Docker development origin is `https://laac.test`. Nginx terminates TLS and forwards secure request
state to PHP-FPM; a one-shot Compose tool owns CA and leaf generation, invoked by `bin/up`. Generated keys stay in the
ignored `.docker/local-tls/`. Only the public CA and trust bundle are mounted into application tooling. Interactive WSL
startup requires an explicit choice before importing the CA into the Windows Current User store; non-interactive
startup never changes host trust. See [Local development](local-development.md).

## PHPDoc Convention

Native parameter and return types are required whenever possible; PHPDoc complements them instead of repeating them.

Every non-trivial public, protected, and private method should carry a short summary explaining why it exists or what
rule it protects — intent, validation rules, side effects, assumptions, failure modes, or architectural boundaries.
Simple getters and setters may omit PHPDoc when the name and signature say everything.

Eloquent models include class-level `@property` annotations for persisted attributes read through model properties.
Keep them in sync when adding columns, casts, or nullable fields:

```php
/**
 * @property int $id
 * @property int $user_id
 * @property string $old_email
 * @property string $new_email
 * @property Carbon $changed_at
 * @property int|null $support_ticket_id
 * @property Carbon|null $reported_at
 */
```

## Documentation Maintenance

Every major milestone ends with a documentation review against the implemented code, and affected Markdown is updated
before the milestone is considered closed. At minimum review the relevant `docs/` files, `README.md` when setup or
operational commands changed, and `AGENTS.md` when working rules changed.

Reference documentation describes **the current state in present tense**. It is not a changelog: the git history
records when something was introduced. Remove stale "future milestone" wording for delivered features, and document
newly introduced routes, commands, environment variables, permissions, activity events, scheduler entries, storage
paths, and operational logs.

Until the first public release, installation guides describe a clean setup of the complete current application and
integration artifacts. They do not provide incremental updates for hypothetical public installations or individual
development milestones. Temporary instructions for a developer's private installation belong outside public guides.
Roadmaps, retained design plans and the original requirements input are historical/planning material, not installation
instructions; reference guides must not inherit their chronological narration.

## Pending Structural Cleanup

Several legacy context directories contain only placeholder READMEs. Planned cleanup:

- The remaining legacy `News` and `Changelog` directories under `app/Application` and `app/Infrastructure` can be removed.
- **Remove** placeholder `README.md` files that only restate their layer's purpose. Keep a context README only when it
  documents something specific to that context.
- Review the remaining `Character`, `Guild`, `House`, `Server` and `Configuration` scaffolding under
  `app/Application` and `app/Infrastructure` against the implemented contexts listed above.
- **Remove** the orphaned empty `Application/Content/` directory at the project root, which is a leftover beside
  `app/` and is not part of any namespace.
