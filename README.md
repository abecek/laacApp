# LAAC Account Maker

LAAC is a web portal for Open Tibia servers. Server owners can publish news and manage player accounts
from an admin panel. Players can browse the world, manage their characters and, on supported engines,
use features such as house auctions and the Item Shop. One installation serves one game world.

| What do you want to do? | What you need | Start here |
| --- | --- | --- |
| Explore the portal and admin panel | Bash and Docker Compose. The default `null` driver runs the portal independently of a game server. | [Quick Start](#quick-start) |
| Show characters, highscores or guilds from my server | A profile with the corresponding reader and a read connection to the game database. Run the initial sync for the chosen feature. | [TFS compatibility](#tfs-compatibility) · [Connect the game database](docs/game-database-transport.md) · [Populate highscores](docs/highscores.md) |
| Run actions in the game, such as house auctions or Item Shop deliveries | A running TFS with the profile's SQL, Lua GlobalEvent and the native extensions required by that feature. LAAC also needs its scheduler and queue worker. | [Features and prerequisites](integrations/tfs/README.md#features-that-require-a-working-game-bridge) · [Set up a local bridge](docs/local-development.md#game-bridge-for-local-tfs) |

## Quick Start

For a fresh local installation, install [Docker Desktop with WSL 2 on Windows](https://docs.docker.com/desktop/features/wsl/)
or [Docker Engine](https://docs.docker.com/engine/install/) with the [Compose plugin on Linux](https://docs.docker.com/compose/install/linux/).
Clone this repository and run the commands below from its root in Bash. On Windows, keep the checkout inside
the WSL distribution. Check that `docker info` and `docker compose version` succeed.

On Windows, add this line to `C:\Windows\System32\drivers\etc\hosts` from an editor running as Administrator.
On Linux, add it to `/etc/hosts`.

```text
127.0.0.1 laac.test
```

Initialize the portal in the fresh checkout.

```bash
bin/up --build
bin/composer install
bin/artisan key:generate
bin/artisan migrate
bin/artisan db:seed
bin/artisan storage:link
bin/npm ci
bin/build
```

Open the [local portal](https://laac.test/) after the build completes. You should see the homepage in the Main theme.
`bin/up` creates `.env` and the local TLS certificate on first use. On WSL it offers to trust the local CA in
Windows. Run `bin/https trust` if you skipped that prompt and want to remove the browser warning.
For Linux certificate trust, see [Local Development](docs/local-development.md#first-run).

### First admin login

On a fresh installation with empty `ADMIN_SEED_*` values, create your first administrator.
Choose your nickname and email, then enter your password at the hidden prompt.

```bash
bin/admin-user-create --nickname=LocalAdmin --email=local-admin@example.test
```

Open the [local admin panel](https://laac.test/admin) and sign in with that email and password.
The command creates a `super_admin`. With the default security settings, scan the QR code in your
authenticator app, enter its six-digit code and store the recovery codes outside LAAC.
You should now see the admin dashboard. [Admin accounts and TOTP](docs/admin.md#admin-two-factor-authentication)

### Optional Demo Data

Seed the sample News and Changelog to see published articles on your local installation.

```bash
bin/seed ContentDemoSeeder
```

Open the [homepage](https://laac.test/) to see the news feed in **Main**. In the admin panel, open
**System Settings → Portal & Content → Appearance**, select **Harbor** under **Public theme**,
save the settings and confirm the change. Reload the homepage to see the same news with Harbor's top
navigation. You can also [preview both themes by URL](docs/theme-system.md#preview-themes-by-url).

| Main homepage | Harbor homepage | Admin dashboard |
| --- | --- | --- |
| [![Main homepage with news between two sidebars](docs/images/onboarding-main.webp)](docs/images/onboarding-main.webp) | [![Harbor homepage with top navigation and account panel](docs/images/onboarding-harbor.webp)](docs/images/onboarding-harbor.webp) | [![Filament dashboard with the admin navigation and LAAC version widget](docs/images/onboarding-admin.webp)](docs/images/onboarding-admin.webp) |

For subsequent starts, follow [Daily Development](docs/local-development.md#daily-development).
For an agent-assisted installation, use the [Local Installation Prompt](docs/local-installation-prompt.md).
For a production server, follow the [deployment guide](docs/deployment.md#installation-and-runtime).

## TFS compatibility

Choose the exact `GAME_DRIVER_PROFILE` for your engine when setting `GAME_DRIVER=tfs`. The table describes
what ships with LAAC. The native patch column refers to C++ source patches that require an engine rebuild.

| Engine and profile | LAAC driver | Profile-specific bridge Lua + SQL | Native patches | Verification scope |
| --- | --- | --- | --- | --- |
| TFS 0.4 · `tfs-0.4` | Account operations | None supplied | None supplied | Account schema and privilege mapping have [fixture tests](tests/Feature/TfsGameDriverAccountIntegrationTest.php). Check your fork's schema. |
| TFS 1.4.2 · `tfs-1.4.2` | Account operations | None supplied | [1.4.2 patch set](integrations/tfs/patches/forgottenserver-1.4.2/) | Native house operations have a version-specific boundary test. End-to-end bridge delivery requires a profile implementation. |
| TFS 1.5 downgrade by Nekiro (8.60) · `nekiro-1.5-8.6` | Account operations, world snapshots and supported game actions | [Installation guide](integrations/tfs/nekiro-1.5-8.6/README.md) | [8.60 patch set](integrations/tfs/patches/nekiro-1.5-8.6/) | LAAC integration tests, [Lua handler tests](tests/Integration/TfsBridge/) and native boundary tests. The guide includes [checks for a running TFS](integrations/tfs/nekiro-1.5-8.6/README.md#functional-checks-before-production). |
| TFS 1.6 · `tfs-1.6` | Account operations | None supplied | [1.6 patch set](integrations/tfs/patches/forgottenserver-1.6/) | Native house operations have a version-specific boundary test. End-to-end bridge delivery requires a profile implementation. |

Account operations cover provisioning, credential updates and enumeration for account reconstruction.
**Planned for TFS 0.4, 1.4.2 and 1.6:** bulk character synchronization, the online player list and death history.
See the [priority and acceptance criteria](docs/roadmap.md#priority-character-data-across-tfs-profiles).
The [driver guide](packages/laac/tfs-game-driver/README.md) lists the capabilities per profile.
For a custom fork, run `bin/artisan game:driver:schema-check` against your configured game database.
The [native test harness](tests/Integration/TfsOperations/run-house.py) exercises patches against simulated
engine boundaries. Verify the intended operation on your own test server and datapack before deployment.

## Features

LAAC is a **modular monolith** built with Laravel. Livewire powers the public portal and Filament powers
the admin panel. See the [architecture guide](docs/architecture.md) for the application layers and their responsibilities.

Game features use **driver capabilities**. For example, the online list reads a snapshot from LAAC's database.
A game driver supplies the reader that imports online players from its engine. Another distribution can use
the same synchronization workflow and public page by implementing that reader and declaring the capability.
See [TFS compatibility](#tfs-compatibility) for the profiles shipped with LAAC and the
[driver development guide](docs/game-driver-development.md) for adding support.

- per-character [avatars and header backgrounds](docs/character-images.md) with private validated uploads,
  owner removal and audited admin moderation;

- delayed [character deletion](docs/character-deletion.md) with password/TOTP confirmation, support-admin cancellation,
  source login blocking, scheduled purge and durable scheduling/completion emails;

- runtime [character creation](docs/character-creation.md) from database/JSON templates with starter equipment,
  account-scoped refresh, and per-character public visibility controls;

- a **public [theme system](docs/theme-system.md)** with shared design tokens and a choice of the default Main theme
  or Harbor with its two-column layout and top navigation dropdowns;
- email verification, authenticated email change, password change/reset, required agreements, and optional agreement
  preferences;
- recovery-key generation, delayed rotation, emergency email change, and dedicated security-report flows;
- public and guest support threads, image attachments, admin replies, internal notes, assignment, duplicate linking,
  auto-close, and attachment retention;
- a **separate Filament admin identity boundary** with custom roles and permissions;
- required or optional admin TOTP with authenticator-app enrollment, single-use recovery codes, and emergency CLI
  reset;
- admin management for admin users, roles, permissions, public-user moderation, and support tickets;
- manual public-account suspension with isolated external-security-reporter support access;
- durable queued ban, shortening, and lift emails for linked LAAC and external TFS bans, with sync deduplication;
- append-only TFS ban-history import and a unified, deduplicated private admin history without retrospective emails;
- **public `en`/`pl`/`br` locale routing**, a persistent language switcher, and canonical language metadata;
- localized News/Changelog and CMS Page editing with publication workflow, sanitized rich text, a reusable
  **storage-neutral Media Library** with reusable albums, a visual thumbnail picker, asset/variant inspection, linked
  usage discovery, preview, SEO metadata, and scheduled atomic XML sitemap generation;
- database-managed topbar/sidebar/footer navigation and time-boxed localized announcement banners;
- versioned [Downloads](docs/downloads.md) and an optional [Public Gallery](docs/content.md#public-gallery);
- an optional [Item Shop](docs/item-shop.md) with an account point balance and source-confirmed TFS delivery;
- optional [Stripe Checkout](docs/stripe-point-payments.md) for buying account points;
- **database-backed [application settings](docs/settings.md)** with environment fallback and CSV import and export;
- localized, versioned Server Rules with shared sanitized rich-text rendering, managed images, admin preview, publishing,
  SEO/sitemap integration, dedicated permissions, and audit events;
- scheduled recovery-key activation, login-history retention, support auto-close, and attachment retention;
- scheduled, idempotent normalization of due CMS entries with content-operations logging;
- optional, server-verified Cloudflare Turnstile protection for selected forms;
- nonce-based Content Security Policy in report-only or enforced mode, with sanitized, rate-limited browser violation
  reporting;
- **separate `app` and `game` database connections** with optional persistent SSH forwarding, safe CLI diagnostics, and
  super-admin connection tests;
- a **package-extensible game-driver API** plus an official TFS account driver with explicit schema profiles, synchronous
  account provisioning and credential updates, neutral account links, and bounded reconciliation;
- an optional **[Game Bridge](docs/game-bridge-communication.md)** for actions that the running game server must
  perform, such as delivering an Item Shop purchase. LAAC queues the command in the game database, a Lua handler
  in TFS executes it, and LAAC reads the recorded result to update the order;
- [bridge monitoring](docs/game-bridge-monitoring.md) lets authorized admins track the command backlog and processing
  times in charts drawn from metrics stored in LAAC. Operators can configure how often LAAC collects samples and
  how long it keeps them;
- import and reconstruction of existing game accounts through single-use recovery links, with admin review,
  resend, and revocation;
- a private game-account dashboard showing link status and owned characters from local projections;
- [game-account bans](docs/bans.md), with independent synchronization, external-ban enforcement, admin moderation,
  private owner-facing ban details, and uncertain-write recovery; optional TFS bridge handlers enforce new bans
  with town-temple relocation and kick, alongside separately authorized per-character administrative kick;
- **atomic bulk character synchronization** with a dry-run preview. The local
  read model is independent of account reconstruction and LAAC ownership;
- localized, rate-limited character search, public profiles, and capped level/skill highscores with vocation filters;
- atomic online snapshots, a localized paginated online list, and profile
  online/offline status backed by fresh local snapshots. Failed source reads retain the last published list;
- [recent deaths](docs/deaths.md) with paginated world history and a separate history on each character's profile;
- private XML-derived vocation names and promotion groups, optional technical-vocation aliases, and character-level
  visibility rules that exclude staff without hiding ordinary characters on privileged accounts;

The current runtime supports one game world. [Guilds and guild wars](docs/guilds.md) provide synchronized public
pages, offline-founder creation, local recruitment/presentation and admin moderation. The
[Game Bridge](integrations/tfs/README.md) supports confirmed guild admission, leaving/removal and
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

**[Durable engine operations](docs/engine-operations.md)** and the
[native house patches](integrations/tfs/patches/house-auctions/README.md) provide bank escrow, primary auction
settlement and player sales. For engine versions with patches and a corresponding LAAC integration, see
[TFS compatibility](#tfs-compatibility). The installation guide covers the native patches, financial SQL,
Lua files and market handoff for `read_write`. The read-only catalog works with the standard TFS binary.

The project currently uses Laravel 12.x, PHP 8.4 in the local container, Livewire 4, and Filament 5. Laravel 12 remains
the selected baseline because the quality-tool dependency set is not yet compatible with Laravel 13's Symfony 8 chain.

## Requirements

Run the project scripts with Bash and the Docker Compose plugin (`docker compose`).

- **Windows** — Install [Docker Desktop for Windows](https://docs.docker.com/desktop/setup/install/windows-install/).
  Enable the [WSL 2 backend and integration with your Linux distribution](https://docs.docker.com/desktop/features/wsl/),
  then clone LAAC inside that distribution's filesystem and run `bin/` commands there.
- **Linux** — Install [Docker Engine for your distribution](https://docs.docker.com/engine/install/) and the
  [Docker Compose plugin](https://docs.docker.com/compose/install/linux/).

Before starting LAAC, run `docker info` and `docker compose version` from that same terminal. The Compose stack
supplies PHP, Composer, Node.js, npm, the databases, Redis, nginx, OpenSSL, and Mailpit.

The development containers use:

- PHP 8.4 FPM, with PHP `^8.4.1` required by Composer, and Composer 2
- Node.js 22 and npm for frontend assets. The locked Vite toolchain requires Node.js 22.12 or later on the 22.x line.
- MariaDB 10.6 for the application and local game databases
- Redis 8 for sessions, cache, and queues
- nginx 1.29 as the local web server
- Mailpit 1.27 as the local SMTP catcher
- Stripe CLI for optional [local Sandbox webhooks](docs/stripe-point-payments.md#forward-webhooks-to-local-development)

For a PHP installation outside Docker, the application and locked production dependencies require:

- `ctype`, `curl`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `mbstring`, `openssl`,
  `pcre`, `session`, and `tokenizer`
- `dom`, `libxml`, `xmlreader`, and `zip`
- `PDO` and `pdo_mysql` for MariaDB
- `redis` when using the default Redis session, cache, and queue configuration
- `gd` with JPEG, PNG, and WebP support for Media Library validation, re-encoding, and thumbnails

The locked development tools also require `phar`, `xml`, and `xmlwriter`. The PHP container includes `pcntl` for
background services, `bcmath`, OPcache, and Xdebug. Xdebug is disabled by default. See the [native deployment
guide](docs/deployment.md#installation-and-runtime) for writable directories, durable media storage, and scheduler and
queue setup. Verify the installed PHP dependency requirements within Docker with:

```bash
bin/composer check-platform-reqs
```

On a native PHP installation, run `composer check-platform-reqs` in the application's directory.

International phone-prefix metadata and phone-number length checks are supplied by the Composer package
`giggsey/libphonenumber-for-php-lite`.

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

## Optional configuration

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

## License

LAAC is distributed under the [MIT License](LICENSE).
