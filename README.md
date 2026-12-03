# LAAC Account Maker

LAAC is a Laravel-based generic account maker and web portal. It is built as a modular monolith with Laravel,
Livewire, Filament, Tailwind CSS, MariaDB, Redis, and Mailpit.

The current application includes:

- per-character [avatars and header backgrounds](docs/character-images.md) with private validated uploads,
  owner removal and audited admin moderation;

- delayed [character deletion](docs/character-deletion.md) with password/TOTP confirmation, support-admin cancellation,
  source login blocking, scheduled purge and durable scheduling/completion emails;

- runtime [character creation](docs/character-creation.md) from database/JSON templates with starter equipment,
  account-scoped refresh, and per-character public visibility controls;

- a public [theme system](docs/theme-system.md) with shared design tokens and a choice of the default Main theme
  or Harbor with its two-column layout and top navigation dropdowns;
- email verification, authenticated email change, password change/reset, required agreements, and optional agreement
  preferences;
- recovery-key generation, delayed rotation, emergency email change, and dedicated security-report flows;
- public and guest support threads, image attachments, admin replies, internal notes, assignment, duplicate linking,
  auto-close, and attachment retention;
- a separate Filament admin identity boundary with custom roles and permissions;
- required or optional admin TOTP with authenticator-app enrollment, single-use recovery codes, and emergency CLI
  reset;
- admin management for admin users, roles, permissions, public-user moderation, and support tickets;
- manual public-account suspension with isolated external-security-reporter support access;
- durable queued ban, shortening, and lift emails for linked LAAC and external TFS bans, with sync deduplication;
- append-only TFS ban-history import and a unified, deduplicated private admin history without retrospective emails;
- public `en`/`pl`/`br` locale routing, a persistent language switcher, and canonical language metadata;
- localized News/Changelog and CMS Page editing with publication workflow, sanitized rich text, a reusable
  storage-neutral Media Library with reusable albums, a visual thumbnail picker, asset/variant inspection, linked
  usage discovery, preview, SEO metadata, and scheduled atomic XML sitemap generation;
- database-managed topbar/sidebar/footer navigation and time-boxed localized announcement banners;
- versioned [Downloads](docs/downloads.md) and an optional [Public Gallery](docs/content.md#public-gallery);
- an optional [Item Shop](docs/item-shop.md) with an account point balance and source-confirmed TFS delivery;
- optional [Stripe Checkout](docs/stripe-point-payments.md) for buying account points;
- database-backed [application settings](docs/settings.md) with environment fallback and CSV import and export;
- localized, versioned Server Rules with shared sanitized rich-text rendering, managed images, admin preview, publishing,
  SEO/sitemap integration, dedicated permissions, and audit events;
- scheduled recovery-key activation, login-history retention, support auto-close, and attachment retention;
- scheduled, idempotent normalization of due CMS entries with content-operations logging;
- optional, server-verified Cloudflare Turnstile protection for selected forms;
- nonce-based Content Security Policy in report-only or enforced mode, with sanitized, rate-limited browser violation
  reporting;
- separate `app` and `game` database connections with optional persistent SSH forwarding, safe CLI diagnostics, and
  super-admin connection tests;
- a package-extensible game-driver API plus an official TFS account driver with explicit schema profiles, synchronous
  account provisioning and credential updates, neutral account links, and bounded reconciliation;
- [bridge monitoring](docs/game-bridge-monitoring.md) with configurable local metric-history collection, retention
  and permission-protected admin charts; chart rendering never queries TFS;
- import and reconstruction of existing game accounts through single-use recovery links, with admin review,
  resend, and revocation;
- a private game-account dashboard showing link status and owned characters from local projections;
- [game-account bans](docs/bans.md), with independent synchronization, external-ban enforcement, admin moderation,
  private owner-facing ban details, and uncertain-write recovery; optional TFS bridge handlers enforce new bans
  with town-temple relocation and kick, alongside separately authorized per-character administrative kick;
- atomic bulk character synchronization and dry-run preview for TFS 1.5 downgrade by Nekiro (8.60). The local
  read model is independent of account reconstruction and LAAC ownership;
- localized, rate-limited character search, public profiles, and capped level/skill highscores with vocation filters;
- atomic online snapshots for TFS 1.5 downgrade by Nekiro (8.60), a localized paginated online list, and profile
  online/offline status backed by fresh local snapshots. Failed source reads retain the last published list;
- [recent deaths](docs/deaths.md) for TFS 1.5 downgrade by Nekiro (8.60), with paginated global history and a separate
  death history on each profile;
- private XML-derived vocation names and promotion groups, optional technical-vocation aliases, and character-level
  visibility rules that exclude staff without hiding ordinary characters on privileged accounts;

The current runtime supports one game world. [Guilds and guild wars](docs/guilds.md) provide synchronized public
pages, offline-founder creation, local recruitment/presentation and admin moderation. The optional
[Lua/SQL game bridge](integrations/tfs/README.md) supports confirmed guild admission, leaving/removal and
member/vice-leader rank changes. See [member management](docs/guild-member-management.md).
See the [recruitment lifecycle](docs/guild-recruitment-lifecycle.md) for invitation/application rules and recovery.
Leadership transfer, permanent-ban succession and delayed dissolution use profile-owned bridge handlers;
see [leadership and dissolution](docs/guild-leadership-and-deletion.md). The default
[guild runtime integration](docs/guild-runtime.md) requires the supplied engine refresh extension and v2 handlers;
it updates online players without disconnecting them. Explicit legacy mode remains offline-only.
Online [guild activity notices](docs/guild-activity-notifications.md) announce recruitment, lifecycle changes
and guild house sales. The installation includes a separate post-ban guild memory refresh retry table.
Rank-definition edits remain deferred. [War agreements](docs/guild-wars.md) support local declarations, consent,
peace/surrender and admin decisions with capability-gated runtime handlers, exact frag limits and source deadlines.
War execution requires the complete bridge installation and the [death-script hook](docs/guild-war-death-hook.md).

[Houses](docs/houses.md) offers a read-only catalog and ownership views. In `read_write`, players can bid on
free houses or list owned houses for sale with an optional Buy Now price. The current guild leader lists a guild
house and an authorized administrator approves the terms. Leadership transfers preserve guild house ownership
and contents. An optional [private house listing fee](docs/houses.md#private-house-listing-fee) charges a fixed
amount in gold or a rate per sqm on publication. The bridge sends the online seller a personal message when
a new private listing is published.

[Durable engine operations](docs/engine-operations.md) and the
[native house patches](integrations/tfs/patches/house-auctions/README.md) provide bank escrow, primary auction
settlement and player sales for TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6. The LAAC house
reader and bridge support the downgrade profile. The installation guide covers the native patches, financial SQL,
Lua files and market handoff for `read_write`. The read-only catalog works with the standard TFS binary.

The project currently uses Laravel 12.x, PHP 8.4 in the local container, Livewire 4, and Filament 5. Laravel 12 remains
the selected baseline because the quality-tool dependency set is not yet compatible with Laravel 13's Symfony 8 chain.

## Requirements

The recommended development environment is Docker Desktop with WSL2 on Windows, or Docker Engine on Linux. The
project command wrappers require a POSIX-compatible shell and Docker Compose v2 (`docker compose`). On Windows, the
first interactive start lets the user either trust the project-local development CA in their Current User certificate
store or continue with browser certificate warnings. With Docker, PHP, Composer, Node.js, the databases, Redis, nginx,
OpenSSL, and Mailpit are supplied by the project containers and do not need to be installed separately on the host.

The containerized stack currently targets:

- PHP `^8.4.1` (PHP 8.4 FPM in the supplied image);
- Composer 2;
- Node.js 22 and npm for frontend development and production asset builds;
- MariaDB 10.6 for both the application and local game databases;
- Redis 8 for sessions, cache, and queues;
- nginx 1.29 as the local web server;
- Mailpit 1.27 as the local SMTP catcher.

A non-Docker PHP installation must provide the extensions required by Laravel and the locked dependency set:

- `ctype`, `filter`, `hash`, `mbstring`, `openssl`, `session`, and `tokenizer`;
- `intl`, `fileinfo`, `PDO`, and `pdo_mysql`;
- `redis` when using the default Redis session, cache, and queue configuration;
- `gd` with JPEG, PNG, and WebP support for Media Library validation, re-encoding, and thumbnails;
- `dom`, `libxml`, `xml`, `xmlreader`, `xmlwriter`, and `zip` for the complete development and quality-tool suite.

International phone-prefix metadata and lenient possible-length validation are supplied by the Composer-installed
`giggsey/libphonenumber-for-php-lite` package; it does not require an additional native extension beyond the listed
PHP requirements.

The supplied PHP image additionally enables `bcmath` and OPcache. Xdebug is included for local debugging but is
disabled by default and is not an application runtime requirement. Native deployments must also provide a writable
Laravel `storage/` and `bootstrap/cache/`, durable storage for the configured media disks, and a scheduler/queue setup
appropriate to the selected configuration. The exact PHP platform requirements of an installed dependency set can be
verified with:

```bash
bin/composer check-platform-reqs
```

## Local Services

- Application: https://laac.test
- Vite development server: https://laac.test:5173
- Mailpit UI: http://localhost:8025
- App database host port: `33061`
- Game database host port: `33062`
- Redis host port: `6379`

Redis is the default local session, cache, and queue backend. Mail delivery is captured by Mailpit.

Human verification is disabled by default. To enable Cloudflare Turnstile, go to **System Settings → Integrations →
Turnstile**, select **Turnstile**, and configure the site key, secret key, allowed hostnames, and protected forms.
You can also configure it via `.env` using `INTEGRATIONS_TURNSTILE_PROVIDER=turnstile`. LAAC verifies each protected
submission with Cloudflare on the server. See [Human Challenge Providers](docs/human-challenge.md) for all settings.

## Quick Start

Add this line to `C:\Windows\System32\drivers\etc\hosts` from an editor running as Administrator:

```text
127.0.0.1 laac.test
```

Then start the project:

```bash
bin/up --build
bin/composer install
bin/artisan key:generate
bin/artisan migrate
bin/artisan storage:link
bin/npm install
bin/build
```

`bin/up` creates `.env` when missing and generates and reuses a project-local CA and TLS certificate. On the first
interactive WSL start, choose whether Windows should trust that CA. Skipping trust is remembered and leaves the
browser certificate warning in place; `bin/https trust` can change that decision later. Open https://laac.test after
the containers are ready. The Windows hosts entry is intentionally left as the only manual host configuration.

To enable encrypted settings overrides and deployment drafts, generate a separate key with
`bin/artisan settings:key:generate` and set `SETTINGS_ENCRYPTION_KEY` in `.env`.
Keep the same key for this environment and back it up securely. See [Application settings](docs/settings.md) and
[CSV import and backup restore](docs/settings.md#save-import-and-export).

Before generating or using a recovery key, let LAAC create and configure a deployment-specific 32-byte HMAC key:

```bash
bin/artisan accounts:recovery-key-secret:generate --key-id=local-v1
bin/clear
```

The command writes the secret to `.env` without printing it and refuses to overwrite an existing configuration unless
`--force` is supplied. Every installation owns a different key; there is deliberately no usable default. See
[Recovery-key lookup secrets](docs/deployment.md#recovery-key-lookup-secrets) before deploying or rotating it.

Admin TOTP is enabled and required by default. Install a free TOTP-compatible application such as Google Authenticator
or Microsoft Authenticator before the first admin login, then scan the enrollment QR and store the displayed recovery
codes outside LAAC. The policy can be changed with `ADMIN_TWO_FACTOR_ENABLED` and `ADMIN_TWO_FACTOR_REQUIRED`; see
[Admin Two-Factor Authentication](docs/admin.md#admin-two-factor-authentication).

Public-user TOTP is controlled independently by `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED` and `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED`. It uses
the same class of free authenticator applications but has separate portal enrollment, recovery codes, and Recovery
Key-assisted delayed reset. It never reads or writes a game-engine `accounts.secret`; see
[Public-user two-factor authentication](docs/auth-model.md#two-factor-authentication).

Public URLs use no prefix for the configured default locale and `/pl` or `/br`-style prefixes for other enabled
locales. See [Internationalization](docs/i18n.md) for configuration and redirect rules.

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
- [Security model](docs/security.md)
- [Logging](docs/logging.md)
- [Database connections](docs/database-connections.md)
- [Game database transport](docs/game-database-transport.md)
- [Game driver architecture](docs/game-driver-architecture.md)
- [Game driver development](docs/game-driver-development.md)
- [Game data ownership](docs/game-data-ownership.md)
- [Game account integration](docs/game-account-integration.md)
- [Houses catalog and ownership](docs/houses.md)
- [Public authentication and recovery](docs/auth-model.md)
- [Admin panel and ACL](docs/admin.md)
- [Support](docs/support.md)
- [Content](docs/content.md)
- [Internationalization and locale routing](docs/i18n.md)
- [Consent and agreements](docs/consent.md)
- [Theme system](docs/theme-system.md)
- [Application settings](docs/settings.md)
- [Downloads](docs/downloads.md)
- [Item Shop](docs/item-shop.md)
- [Stripe point payments](docs/stripe-point-payments.md)
- [Human challenge providers](docs/human-challenge.md)
- [Deployment](docs/deployment.md)
- [Near-term roadmap](docs/roadmap.md)
- [Code quality](docs/quality.md)
- [Functional testing scenarios](docs/functional-testing.md)

The original project brief is retained under `docs/input/` as historical input. It is not the source of truth for the
current implementation.
