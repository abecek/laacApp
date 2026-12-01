# Project instructions

This repository contains a Laravel + Livewire + Filament Account Maker / Web Portal.

## Main principles

- Use Laravel best practices.
- Keep business logic out of Livewire components, Filament resources, controllers, Blade views, and Eloquent models.
- Livewire is the public UI layer.
- Filament is the admin UI layer only.
- Domain/application logic must live in dedicated actions, services, DTOs, value objects, policies, and infrastructure adapters.
- Do not copy code or architecture from MyAAC. MyAAC may be used only as a functional reference.

## Architecture rules

- Use a modular monolith organized by business context under `app/Domain`, `app/Application`, and `app/Infrastructure`.
- `app/Domain` contains context enums, domain contracts (interfaces), and pure policies that are functions of their
  input. It currently holds no value objects or domain services, and it must not depend on any other layer.
- `app/Application` contains use cases, actions, DTOs, and application services. It owns orchestration, validation,
  persistence coordination, and side effects, and is deliberately where most business logic lives.
- Do not create an empty `app/Domain` or `app/Infrastructure` subdirectory just to mirror an application context that
  has no domain types or adapters yet.
- When an application class passes roughly 300 lines or mixes several unrelated rules, extract a policy or value object
  into `app/Domain` instead of adding another private method.
- `app/Infrastructure` contains adapters for external systems such as TFS/game DB access, human-challenge providers, and
  theme resolving.
- `app/Models` holds Eloquent persistence models beside the layers, not inside them. This is a deliberate Laravel
  concession; keep context subdirectory names aligned with `app/Application` so the pairing stays obvious.
- `app/Support` contains shared infrastructure-neutral utilities only.
- Keep Eloquent models focused on persistence concerns such as relationships, casts, scopes, and simple accessors.
- Put new presentation-only ViewModels and label/formatting helpers under the owning context's `ViewModels`
  namespace (for example `App\Application\GameHouse\ViewModels`); never use one global cross-domain mapper.
  ViewModels may shape existing data for display, but must not own persistence queries, authorization, monetary
  calculations, transactions or business side effects. Split mixed classes before moving their presentation part.
  Existing presentation helpers are tracked for a coordinated refactor; do not relocate isolated classes ad hoc.
- Every HTTP request should have a `correlationId` available through the correlation context. Do not confuse it with the OS process ID.

## Public frontend styling

- Use reusable CSS classes for recurring public UI styles. Keep Tailwind utilities in Blade for local layout,
  spacing and responsive behavior.
- Share a CSS class or design token when elements serve the same purpose and should change together. Use separate
  classes or tokens for independent roles, even when their default values match. Badges can share shape and spacing
  while their colors depend on what each badge communicates.
- Define raw colors in theme palettes and reference semantic tokens in public styles and views. See
  [Theme System](docs/theme-system.md#styling-contract) for examples.

## Application settings

- Name settings exposed in the admin panel `TAB_SECTION_FIELD` in uppercase snake case. Use stable English
  identifiers that correspond to the visible tab and section, such as `SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME`.
  Follow the prefix of neighboring fields in the same section.
  Keep identifiers stable across translations, section moves and reordering.
- Use the catalog key for database defaults, database overrides and CSV. Use the same environment key for new settings.
  Keep existing deployment environment names stable with an explicit catalog mapping.
  Mark pre-boot and external-service settings as deployment drafts. Apply them through the deployment process.
  Store secret drafts using the settings encryption key and keep that key in the environment outside Settings.
- End duration keys with `_TIME`. Write an explicit unit (`s`, `m`, `h` or `d`) in `.env` and `.env.example`.
  Use the largest supported unit that represents the duration exactly, such as `30d` for `2592000s`.
  Apply the unit to each item in a list of durations. Use `_SCHEDULE` for cron expressions and keep count-based
  rate limits and counters named for what they count.
- End byte-size setting keys with `_SIZE`. Write an explicit unit in deployment examples, such as `16KiB`
  or `100MB`. Use decimal units for powers of 1000 and binary units for powers of 1024. Pixel dimensions and
  item counts retain their own suffixes.
- Reuse the settings catalog and shared duration and file size parsers. Validate format and bounds when saving
  and reading these settings. Preserve the consumer's base unit without rounding. See [Application settings](docs/settings.md).
- Use a setting-specific impact note for changes that can affect access, security, availability of a core workflow,
  authority to change live game state, or permanently delete data. The impact also triggers save confirmation.

## Project navigation with Graphify

- When `graphify-out/graph.json` exists, use scoped Graphify queries to locate dependencies, entry points, and related
  tests during architecture or cross-module analysis. Follow the installed Graphify skill when available.
- Read only the relevant graph results rather than loading the entire graph JSON into context.
- Treat the graph and `GRAPH_REPORT.md` as snapshots. Verify findings against current source code and maintained
  documentation before making changes or asserting behavior, especially after commits or local edits.
- If the graph or tool is missing, stale, or incomplete, continue with targeted source searches; do not block work or
  rebuild the whole graph automatically for a simple lookup.

## Technical defaults

### Local TFS reference sources

Operator-provided reference trees may be available for read-only engine/API comparisons. In this workspace the first
three have been supplied as sibling checkouts of the application; discover their locations rather than treating
them as installation requirements:

- Nekiro TFS 1.5 downgrade, Tibia 8.60: `tfs/TFS-1.5-Downgrades-8.60-source`.
- TFS 1.4.2, Tibia 10.98: `tfs-forgottenserver-1.4.2`.
- TFS 1.6, Tibia 13.10: `tfs-forgottenserver-1.6`.
- Operator EK/Nekiro fork, Tibia 8.60: an external operator-supplied checkout; obtain its current path explicitly.

Public scripts and installation guides must not hard-code a contributor's local checkout paths. Accept source paths
as explicit arguments. Patch contract tests must run against shipped artifacts without private engine checkouts.

Their presence does not imply a supported LAAC driver profile or that a deployed binary matches these sources.
Check the relevant version's implementation, not only Lua method names; ownership/lifetime handling differs
between engines. Do not modify or deploy these reference engines without a scoped implementation request.

### Application runtime

- Target PHP 8.4 if compatible with selected packages.
- Use Nginx + PHP-FPM, not Apache.
- Use MariaDB 10.6.x locally.
- Use two database connections:
  - `app` for Laravel application data
  - `game` for TFS database data
- Use Redis for cache and queue.
- Use Mailpit locally.
- Use Laravel Mail/Notifications, not PHPMailer directly.
- Use Laravel Scheduler for scheduled tasks.

### Private staging and shared live TFS

- Since 2026-11-25, LAAC has a private staging deployment at `https://laac.eternalkingdoms.pl/`, protected by HTTP
  Basic Auth. It is used by the operator for testing and rehearsing deployment. LAAC has yet to be released publicly.
- Staging runs on the same dedicated host as the live Eternal Kingdoms TFS. It connects to the game database through
  an SSH tunnel and communicates with the engine through the LAAC bridge. Local LAAC development also connects to
  that same live TFS. A local LAAC process can therefore affect live game state.
- The staging runbook and operational scripts are maintained in the operator's `eternalKingdomsDemo` checkout at
  `C:\otsDev\www\eternalKingdomsDemo`. In WSL, read `/mnt/c/otsDev/www/eternalKingdomsDemo/README.laac-operations.md`
  before operating the deployment. Use `control_laac.sh` with `stop`, `status`, or `start` to manage staging.
  Use `refresh_laac.sh` to refresh the running application and `deploy_laac.sh` to deploy a revision, as documented
  in the runbook.
- Keep automated tests isolated from the live TFS. Explicitly configure test databases or fakes for game reads,
  game writes, and bridge operations. Before running a manual test against EK, check the effective connections and
  identify what it reads, writes, or queues. Small, understood discrepancies are acceptable during testing. Changes
  that could damage live data or leave it materially inconsistent require a safe test setup.
- If staging activity could interfere with a live test or make its writes unsafe, tell the operator before running
  it. State when to stop staging, whether pausing its scheduler and queue is sufficient, and when to resume it.
  Account for HTTP writes and bridge commands already delivered to TFS when deciding what must be stopped.

## Code quality

- Follow PSR standards.
- Use Laravel Pint, PHPStan/Larastan, PHPMD, and PHPUnit.
- Keep tests independent of local `.env` settings. Set any configuration that affects the scenario explicitly
  in the test or its setup, using `config()->set(...)` for Laravel settings. For feature flags that change
  behavior, set the flag explicitly in each scenario and cover both states where relevant.
- Use a hard 120-character line-length limit in PHP classes, tests, config files, and project scripts.
- Blade/templates may exceed 120 characters only as a justified readability exception, not as a default.
- Do not use cryptic variable names.
- Use clear camelCase variable and method names.
- Name application-owned getters `get...`, setters `set...`, and boolean predicates `is...`.
  Typed configuration accessors use `getIntegerConfigValue` / `getBooleanConfigValue`; a semantic boolean getter
  uses `isEnabled`, `isOutbidMailEnabled`, etc. Use intent-revealing verbs for calculations (`calculate...`),
  validation (`assert...` / `validate...`) and commands; a method is not a getter merely because it returns data.
  Preserve framework/driver-interface method names and Eloquent relationship conventions such as `character()`.
- When a signature spans multiple lines, put each parameter on its own line, with the closing parenthesis on a
  separate line and a trailing comma. Use multi-line promoted constructors for multiple dependencies.
- Format non-trivial query chains one operation per line. Give nested subqueries descriptive local variables
  instead of embedding several builders in one expression. In multi-line arrays, put each key/value on its own line.
  Keep notification text, links and other compound expressions readable through named locals, within 120 characters.
- Code comments and technical documentation must be written in English.
- Map enum/protocol codes to English presentation labels in feature-specific mappers before translation.
  Do not use raw storage codes as JSON translation keys or combine unrelated domains in a global label mapper.
  Add label translations to non-English catalogs; keep protocol values unchanged in storage, forms and the bridge.
- In Lua, write `if`, `elseif` and `else` bodies on separate indented lines, even for a single assignment or return.
  Do not compress conditional branches or their closing `end` onto the same line as executable statements.
- Name Lua boolean predicates with `is...`, getters with `get...`, and setters with `set...`.
  Keep action verbs for operations with side effects, even when they return a success boolean (for example refresh,
  save or kick). Do not rename native engine APIs or required engine callbacks; apply this rule to our wrappers.
- Native PHP parameter types and return types are required whenever possible.
- Order class methods as constructor, public, protected, then private. Depart from this order only when there is a
  clear readability reason. For example, PHPUnit setup and teardown may precede test methods to show fixture
  initialization and cleanup first. Explain exceptions that are not otherwise obvious.
- Add short, useful PHPDoc summaries to non-trivial public, protected, and private methods.
- PHPDoc must explain intent, validation rules, side effects, assumptions, or why a method exists. It must not only repeat native parameter and return types.
- Simple getters and setters may omit PHPDoc only when their intent is completely obvious.
- Middleware, services, actions, DTOs, value objects, adapters, and domain/application classes should prefer useful method PHPDoc summaries.
- Document every meaningful exception that can escape a method with `@throws`, including exceptions propagated
  from called methods. Add the condition that triggers the exception when it is not obvious from the type.
- When a method catches and handles an exception, do not list it as escaping. If the method wraps or translates
  it, document the resulting exception type. Use the most specific applicable types; do not use a broad
  `@throws Throwable` or `@throws Exception` to hide known, more specific exceptions.
- An open framework boundary (for example Laravel transaction lifecycle listeners) may genuinely propagate
  `Throwable`. Document that residual contract explicitly with its cause, alongside known specific exception types;
  do not replace them with the broad type, suppress IDE warnings, or catch/wrap programming errors merely to narrow
  PHPDoc. Propagate the documented contract through callers unless they actually handle or translate the failure.
- Import exception types referenced in PHPDoc with `use` and use their short names (or import aliases) in
  `@throws`, even if the types are referenced only in the docblock. Types in the same namespace need no import.
- Do not use `@inheritdoc` or `{@inheritdoc}`. Write method-specific documentation where needed, including
  any exception behavior relevant to callers, rather than relying on an inheritance tag.
- Name every custom exception class with the `Exception` suffix, including subclasses of other custom exceptions.
  Match the PSR-4 filename to the class name and use that name consistently in imports, catches, PHPDoc and tests.
- Prefer `use` imports plus short class names; tolerate full FQCN mostly in templates and only when it keeps existing code clearer.

## Documentation structure

- Organize documentation from general concepts to specific workflows. Start with the feature's purpose,
  basic functionality and operating modes. Introduce prerequisites and shared behavior before features
  that depend on them.
- Put implementation details, recovery procedures and edge cases after the workflow they support.
  For example, introduce the house catalog and `read_write` mode before documenting player sales.

## Milestone closeout

- LAAC has not had its first public release. Until that release, assume a clean installation of the complete
  current application and integration artifacts. The developer's private installation is not a supported public
  upgrade scenario. Do not add "for an existing installation", "run only missing installers", per-milestone SQL
  upgrade sections, or migration-by-migration deployment instructions to public documentation.
- Installation guides must present the full current SQL sequence, Lua file set, prerequisites and activation steps
  in their proper sections. Add public upgrade instructions only after published versions actually exist.
  If explicitly requested, keep temporary instructions for the developer's local update separate from public guides.
- MariaDB bridge SQL installers must be repeatable without deleting data: use `CREATE OR REPLACE PROCEDURE`
  for routine definitions and guarded table/index creation. Preserve routine grants and test complete reinstallation.
  `IF NOT EXISTS` is not a substitute for an explicit schema migration when table definitions change.
- After every major milestone, review the current project documentation against the code that was actually delivered.
- Update affected Markdown files before treating the milestone as closed.
- Check at least the relevant context docs under `docs/`, `README.md` when user-facing setup changed, and this
  `AGENTS.md` file when working rules changed.
- Remove stale "future milestone" wording when a feature has been implemented, and document newly introduced commands,
  configuration keys, permissions, activity events, routes, schedulers, and operational logs.
- Write reference documentation in present tense describing the current state. Do not phrase it as a changelog: the git
  history records when a feature arrived, so prefer "X works as follows" over "Milestone N adds X".
- When a milestone touches a document that still contains milestone narration, clean the sections it touches.
- Respect each document's scope: shared guides explain common mechanisms and genuine exceptions, not a per-feature
  inventory of behavior that already follows those mechanisms. Keep functional rules in the owning context docs;
  use short links from other guides instead of duplicating workflows. Deployment describes installing and operating
  the complete current application, not applying individual development-milestone migrations.
