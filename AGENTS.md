# Project instructions

This repository contains a Laravel + Livewire + Filament Open Tibia Account Maker / Web Portal.

## Main principles

- Use Laravel best practices.
- Keep business logic out of Livewire components, Filament resources, controllers, Blade views, and Eloquent models.
- Livewire is the public UI layer.
- Filament is the admin UI layer only.
- Domain/application logic must live in dedicated actions, services, DTOs, value objects, policies, and infrastructure adapters.
- Do not copy code or architecture from MyAAC. MyAAC may be used only as a functional reference.

## Architecture rules

- Use a modular monolith organized by business context under `app/Domain`, `app/Application`, and `app/Infrastructure`.
- `app/Domain` contains business rules, value objects, domain services, and domain contracts.
- `app/Application` contains use cases, actions, DTOs, and application services that coordinate domain behavior.
- `app/Infrastructure` contains adapters for databases, TFS/game DB access, filesystem, mail, logging, theme resolving, and other external systems.
- `app/Support` contains shared infrastructure-neutral utilities only.
- Keep Eloquent models focused on persistence concerns such as relationships, casts, scopes, and simple accessors.
- Store non-secret application configuration in the app database in future milestones; credentials and secrets must remain in `.env`.
- Every HTTP request should have a `correlationId` available through the correlation context. Do not confuse it with the OS process ID.

## Technical defaults

- Target PHP 8.4 if compatible with selected packages.
- Use Nginx + PHP-FPM, not Apache.
- Use MariaDB 10.6.x locally.
- Use two database connections:
  - `app` for Laravel application data
  - `game` for TFS/Open Tibia database data
- Use Redis for cache and queue.
- Use Mailpit locally.
- Use Laravel Mail/Notifications, not PHPMailer directly.
- Use Laravel Scheduler for future scheduled tasks.

## Code quality

- Follow PSR standards.
- Use Laravel Pint, PHPStan/Larastan, PHPMD, and PHPUnit.
- Use a hard 120-character line-length limit in PHP classes, tests, config files, and project scripts.
- Blade/templates may exceed 120 characters only as a justified readability exception, not as a default.
- Do not use cryptic variable names.
- Use clear camelCase variable and method names.
- Code comments and technical documentation must be written in English.
- Native PHP parameter types and return types are required whenever possible.
- Add short, useful PHPDoc summaries to non-trivial public, protected, and private methods.
- PHPDoc must explain intent, validation rules, side effects, assumptions, or why a method exists. It must not only repeat native parameter and return types.
- Simple getters and setters may omit PHPDoc only when their intent is completely obvious.
- Middleware, services, actions, DTOs, value objects, adapters, and domain/application classes should prefer useful method PHPDoc summaries.
- Prefer `use` imports plus short class names; tolerate full FQCN mostly in templates and only when it keeps existing code clearer.

## Milestone closeout

- After every major milestone, review the current project documentation against the code that was actually delivered.
- Update affected Markdown files before treating the milestone as closed.
- Check at least the relevant context docs under `docs/`, `README.md` when user-facing setup changed, and this
  `AGENTS.md` file when working rules changed.
- Remove stale "future milestone" wording when a feature has been implemented, and document newly introduced commands,
  configuration keys, permissions, activity events, routes, schedulers, and operational logs.
