# Architecture

This project is a Laravel modular monolith for an Open Tibia account maker and web portal. The codebase is organized by both layer and business context so that future modules can grow without moving business rules into UI classes or persistence models.

## Layers

`app/Domain` contains business rules, value objects, domain services, and domain contracts. Domain code should not depend on Livewire, Filament, controllers, Blade views, or concrete infrastructure adapters.

`app/Application` contains use cases, actions, DTOs, and application services. Application code coordinates domain behavior and calls infrastructure through explicit contracts when needed.

`app/Infrastructure` contains concrete adapters for databases, TFS/game DB integration, filesystem, mail, logging, theme resolving, and other external systems.

`app/Support` contains shared utilities that are not tied to a specific business context and do not contain business workflows.

## Contexts

The initial contexts are Account, Character, Guild, House, News, Changelog, Server, Content, Theme, GameDatabase, Logging, and Configuration. Milestone 2 only creates the places for those contexts. It does not implement CRUD flows, Eloquent models, Livewire components, Filament resources, or business services.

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

Admin ACL is custom app-database state under `admin_roles`, `admin_permissions`, and their pivot tables. Business CRUD
resources are intentionally deferred so admin resources can later delegate to application services instead of holding
domain workflows in Filament classes. See `docs/admin.md` for the current foundation.

## Public Controller Structure

Public controllers live under `app/Http/Controllers/Public` and should be grouped by feature area once a context has more than a trivial number of entry points. This keeps routing readable without changing public URLs or route names.

The current public controller groups are:

- `Public/Abstracts` for shared abstract controller base classes such as `PublicThemeController`.
- `Public/Account` for authenticated account dashboard and account management entry points.
- `Public/Auth` for login, logout, registration, email verification, and guest password flows.
- `Public/Content` for homepage, news, and changelog entry points.
- `Public/Server` for public server pages such as server rules, future highscores, characters, guilds, and server info.
- `Public/Support` for public support pages and future ticket entry points.

When moving or adding a controller, keep the file path, PHP namespace, and `routes/web.php` import aligned. Routes may remain thin and named exactly as before while pointing at the new namespaced class.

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

The `game` connection points to the TFS/Open Tibia database. Game database access must always use the configured `game` connection and must never hardcode credentials.

Future game database checks and upgrades should use dedicated commands and patch directories such as `database/game/schema`, `database/game/patches`, and `database/game/seeds`. Normal Laravel migrations must not silently alter the game database.

## Correlation ID Foundation

Every HTTP request receives a `correlationId` through `AssignCorrelationId` middleware. If a valid `X-Correlation-Id` header is provided, it is reused. Otherwise, a new ULID is generated. The value is available during the request through `CorrelationContext` and returned in the `X-Correlation-Id` response header.

This is only the foundation for later logging work. It is not the complete domain logging architecture.

## Future Logging Architecture

Logging work should use domain-specific logger abstractions and channels such as accounts, players, guilds, game database, admin, mail, security, and scheduler logs. Domain and application code should depend on logger abstractions instead of scattering direct `Log` facade calls. Shared formatting concerns belong in the generic domain logger foundation so concrete loggers keep only domain event methods.

Log entries must include process ID and correlation ID, mask secrets, and avoid passwords, hashes, tokens, API keys, database credentials, and session identifiers.

## Theme System

The public theme system starts with the `main` theme and a Blade view resolver. Theme resolving belongs in Infrastructure behind a Domain contract, while routes and future UI entry points should use the Application service instead of hardcoding theme view names.

The active public theme currently comes from configuration and defaults to `main`. Future child themes should fall back to `main` when they do not provide a requested page, layout, or partial. See `docs/theme-system.md` for the current structure and intentionally deferred work.

## Configuration

The Configuration context will manage non-secret application settings in the `app` database in a later milestone. Credentials, SMTP passwords, database passwords, API keys, and other secrets must remain in environment variables and must not be moved into the database or admin UI.
