# LAAC Account Maker

LAAC is a Laravel-based generic account maker and web portal. It is built as a modular monolith with Laravel,
Livewire, Filament, Tailwind CSS, MariaDB, Redis, and Mailpit.

The current application includes:

- a public theme with homepage, news, changelog, registration, authentication, account, and support pages;
- email verification, password change/reset, required agreements, and optional agreement preferences;
- recovery-key generation, delayed rotation, emergency email change, and dedicated security-report flows;
- public and guest support threads, image attachments, admin replies, internal notes, assignment, duplicate linking,
  auto-close, and attachment retention;
- a separate Filament admin identity boundary with custom roles and permissions;
- admin management for admin users, roles, permissions, public-user moderation, and support tickets;
- manual public-account suspension with isolated external-security-reporter support access;
- public `en`/`pl`/`br` locale routing, a persistent language switcher, and canonical language metadata;
- localized News/Changelog and CMS Page editing with publication workflow, sanitized rich text, managed image uploads,
  preview, SEO metadata, and scheduled atomic XML sitemap generation;
- database-managed topbar/sidebar/footer navigation and time-boxed localized announcement banners;
- localized, versioned Server Rules with shared sanitized rich-text rendering, managed images, admin preview, publishing,
  SEO/sitemap integration, dedicated permissions, and audit events;
- scheduled recovery-key activation, login-history retention, support auto-close, and attachment retention;
- scheduled, idempotent normalization of due CMS entries with content-operations logging;
- separate `app` and `game` database connections. Real TFS provisioning and game-account synchronization remain
  intentionally deferred.

The project currently uses Laravel 12.x, PHP 8.4 in the local container, Livewire 4, and Filament 5. Laravel 12 remains
the selected baseline because the quality-tool dependency set is not yet compatible with Laravel 13's Symfony 8 chain.

## Local Services

- Application: http://localhost:8080
- Mailpit UI: http://localhost:8025
- App database host port: `33061`
- Game database host port: `33062`
- Redis host port: `6379`

Redis is the default local session, cache, and queue backend. Mail delivery is captured by Mailpit.

## Quick Start

```bash
cp .env.example .env
bin/up --build
bin/composer install
bin/artisan key:generate
bin/artisan migrate
bin/artisan storage:link
bin/npm install
bin/build
```

Open http://localhost:8080 after the containers are ready.

Public URLs use no prefix for the configured default locale and `/pl` or `/br`-style prefixes for other enabled
locales. See [Architecture](docs/architecture.md#public-i18n-routing) for configuration and redirect rules.

## Quality Checks

```bash
bin/quality
```

Individual wrappers are documented in [bin/README.md](bin/README.md).

## Optional Demo Data

Public news and changelog pages can be populated locally with deterministic demo content:

```bash
bin/seed ContentDemoSeeder
```

Agreement demo data and the first admin identity are created separately. See [docs/consent.md](docs/consent.md) and
[docs/admin.md](docs/admin.md) before seeding those areas.

## Documentation

- [Local development](docs/local-development.md)
- [Architecture](docs/architecture.md)
- [Database connections](docs/database-connections.md)
- [Public authentication and recovery](docs/auth-model.md)
- [Admin panel and ACL](docs/admin.md)
- [Support](docs/support.md)
- [Content](docs/content.md)
- [Consent and agreements](docs/consent.md)
- [Theme system](docs/theme-system.md)
- [Deployment](docs/deployment.md)
- [Code quality](docs/quality.md)

The original project brief is retained under `docs/input/` as historical input. It is not the source of truth for the
current implementation.
