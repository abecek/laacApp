# LAAC Account Maker

LAAC is an account maker and web portal for one Open Tibia game world. **The basic setup works with an unmodified
TFS server.** Players can register game accounts through a direct database connection. On compatible profiles they
can also create characters and browse world data. **Game Bridge** is an optional installation for actions the
running game must perform, such as settling a house auction or admitting a guild member.

| Setup | What it enables | What to install or configure |
| --- | --- | --- |
| **Basic · portal only** | Explore the public site, publish content and use the admin panel before connecting a game server. | Start with Bash and Docker Compose. Keep the default `null` driver and set `GAME_ACCOUNT_INTEGRATION_ENABLED=false` for portal-only registration. [Quick Start](#quick-start) |
| **Basic · connected to TFS** | Register game accounts and update credentials. Supported profiles also provide character creation and world listings such as highscores, guilds and houses. | Select the TFS driver and matching schema profile. Configure a read connection for world syncs and a separate runtime SQL user for writes. Game-account integration is enabled by default. This setup needs no TFS Lua files or source patches. [Game account setup](docs/game-account-integration.md#enabling-the-integration) · [TFS compatibility](#tfs-compatibility) · [Database connection](docs/game-database-transport.md) |
| **Game Bridge** | Execute live moderation, guild and war operations, house auctions and native Item Shop deliveries. | Add the bridge tables and SQL routines, install the profile’s Lua files and register its GlobalEvent in TFS. Apply the C++ source patches and rebuild TFS for features that require native support. Run the LAAC scheduler and queue worker. [Requirements by feature](integrations/tfs/README.md#features-that-require-a-working-game-bridge) · [Local bridge setup](docs/local-development.md#game-bridge-for-local-tfs) |
| **Standalone shop plugin** | Deliver single-item parcels to online or offline characters without Game Bridge on TFS 0.4 rev. 3777 and TFS 1.5 downgrade by Nekiro (8.60). | Install two game database tables and one Lua GlobalEvent, configure the mailbox and run the shop scheduler. The stock TFS binary is sufficient. [Parcel plugin installation](integrations/tfs/standalone-parcel/README.md) |

## Quick Start

**We recommend using an AI coding agent for your first local installation.** Open your LAAC checkout in the agent
and ask it to set up and verify the local environment using the [Local Installation Prompt](docs/local-installation-prompt.md).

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
For a production server, follow the [deployment guide](docs/deployment.md#installation-and-runtime).

## TFS compatibility

Choose the exact `GAME_DRIVER_PROFILE` for your engine when setting `GAME_DRIVER=tfs`. The table describes
what ships with LAAC. The native patch column refers to C++ source patches that require an engine rebuild.

| Engine and profile | LAAC driver | Profile-specific bridge Lua + SQL | Native patches | Verification scope |
| --- | --- | --- | --- | --- |
| TFS 0.4 rev. 3777 · `tfs-0.4` | Accounts, character creation/deletion, world snapshots and standalone shop parcels | [Guilds and wars, house auctions, sales and rent, moderation, login restrictions, Item Shop, ping and metrics](integrations/tfs/tfs-0.4/README.md) | [0.4 native patches](integrations/tfs/patches/tfs-0.4-3777/) | House purchases, resale, rent, repossession and receipt replay verified on a local 3777 engine with offline characters. Other workflows require running-engine verification. [Stock MariaDB and delivery fixtures](tests/Integration/TfsOperations/legacy-world.py). |
| TFS 1.4.2 · `tfs-1.4.2` | Account, character and world operations | [Profile installation](integrations/tfs/tfs-1.4.2/README.md) | [1.4.2 patch set](integrations/tfs/patches/forgottenserver-1.4.2/) | **Implemented, not tested** end to end. Native house operations have a version-specific boundary test. |
| TFS 1.5 downgrade by Nekiro (8.60) · `nekiro-1.5-8.6` | Account operations, world snapshots and supported game actions | [Installation guide](integrations/tfs/nekiro-1.5-8.6/README.md) | [8.60 patch set](integrations/tfs/patches/nekiro-1.5-8.6/) | LAAC integration tests, [Lua handler tests](tests/Integration/TfsBridge/) and native boundary tests. The guide includes [checks for a running TFS](integrations/tfs/nekiro-1.5-8.6/README.md#functional-checks-before-production). |
| TFS 1.6 · `tfs-1.6` | Account, character and world operations | [Profile installation](integrations/tfs/tfs-1.6/README.md) | [1.6 patch set](integrations/tfs/patches/forgottenserver-1.6/) | **Implemented, not tested** end to end. Native house operations have a version-specific boundary test. |

Account operations cover provisioning, credential updates and enumeration for account reconstruction.
Character synchronization, online lists and death history use the read connection independently of Game Bridge.
The [driver guide](packages/laac/tfs-game-driver/README.md) lists the capabilities per profile.
For a custom fork, run `bin/artisan game:driver:schema-check` against your configured game database.
The [native test harness](tests/Integration/TfsOperations/run-house.py) exercises patches against simulated
engine boundaries. Verify the intended operation on your own test server and datapack before deployment.

## Features

LAAC is a **modular monolith** built with Laravel, with Livewire on the public portal and Filament in the admin
panel. Game integrations use a **package-extensible driver API**. Each profile declares the readers and writers it
supplies. Check [TFS compatibility](#tfs-compatibility) before enabling a game feature.
[Architecture](docs/architecture.md) · [Driver development](docs/game-driver-development.md)

The project currently uses Laravel 12.x, PHP 8.4 in the local container, Livewire 4, and Filament 5. Laravel 12 remains
the selected baseline because the quality-tool dependency set is not yet compatible with Laravel 13's Symfony 8 chain.

### Basic setup · portal features

These features run in LAAC without Game Bridge. External services such as Stripe and Turnstile use their own configuration.

- **Public themes and localization.** Choose Main or Harbor. Both support localized routes, a persistent language
  switcher and canonical language metadata for English, Polish and Brazilian Portuguese. [Theme system](docs/theme-system.md)
- **Multilingual CMS Pages with rich-text editing and private preview.** Edit each language in its own tab,
  add images and tables, and preview the saved translation in the public theme. Keep a page in draft, schedule
  it for publication or publish it immediately. Saving edits to a page that is already live updates its public
  content immediately. [CMS Pages](docs/content.md#cms-pages)
- **News, Changelog and Media Library.** Publish localized news, changelog entries and versioned Server Rules.
  Organize reusable images into albums, inspect image variants and see where each asset is used. Content tools
  include publication permissions, audit events and sitemap generation. [Content](docs/content.md)
- **Admin-configurable navigation.** Manage topbar, sidebar and footer links, and schedule localized announcement
  banners. The portal also supports versioned [Downloads](docs/downloads.md) and an optional [Gallery](docs/content.md#public-gallery).
- **Player accounts and support.** Email verification and changes, password changes and resets, versioned agreements,
  recovery keys, emergency email changes and security reports. Support threads include guest access, image attachments,
  admin replies, internal notes, assignment, duplicate linking, scheduled auto-close and attachment retention.
- **Separate admin identities and permissions.** Filament has its own users, roles and permissions, authenticator-based
  TOTP, single-use recovery codes and emergency CLI reset. Admins can suspend a portal account while preserving
  isolated support access for an external security reporter.
- **Settings and security.** Database-backed [settings](docs/settings.md) support environment fallback and CSV import
  and export. Security controls include scheduled recovery-key activation and login-history retention, optional
  server-verified Turnstile, and nonce-based Content Security Policy with rate-limited violation reporting.
- **Item Shop catalog, wallet and payments.** Admins manage offers and point balances in LAAC. Players can buy points
  through [Stripe Checkout](docs/stripe-point-payments.md). The delivery requirements for spending those points in
  the game are listed below. [Item Shop](docs/item-shop.md)

### Basic setup · direct TFS database access

These features work without Game Bridge, added Lua scripts or a recompiled engine. **Read** means the driver imports
or queries game data. **Write** means the operation also needs the appropriate runtime SQL grants.
LAAC separates its application and game connections and supports SSH forwarding, CLI diagnostics and admin connection tests.

| Feature | Game access | What players and admins can do |
| --- | --- | --- |
| **Game accounts** | Read / write | Register a linked TFS account and update its credentials. Reconstruct existing accounts through single-use recovery links with admin review, resend and revocation. The account dashboard shows link status and owned characters. [Account integration](docs/game-account-integration.md) |
| **Characters and world listings** | Read | Import character snapshots, preview syncs with a dry run, and publish searchable profiles, level and skill highscores, online status and recent deaths. The online list retains the last published snapshot after a failed read. Vocation labels and visibility rules control public presentation. [Highscores](docs/highscores.md) · [Recent deaths](docs/deaths.md) |
| **Character management** | Write for creation and deletion | Create characters from database or JSON templates with starter equipment. Schedule deletion with password/TOTP confirmation, source login blocking, support cancellation, purge and email notices. Public visibility, avatars and header images are managed in LAAC for synchronized characters. [Creation](docs/character-creation.md) · [Deletion](docs/character-deletion.md) · [Images](docs/character-images.md) |
| **Guilds, wars and houses** | Read for public listings | Browse guilds, war records, houses and ownership. Guild presentation and recruitment requests are managed in LAAC. Explicit legacy guild creation can use direct SQL for an eligible offline founder. Accepting a recruit into the game guild uses the bridge. [Guilds](docs/guilds.md) · [Recruitment](docs/guild-recruitment-lifecycle.md) · [Houses](docs/houses.md) |
| **Game-account bans** | Read for import, write for the direct backend | Synchronize external bans, import ban history, show private owner details and queue deduplicated notification emails. The explicitly selected direct backend supports SQL ban changes. Live enforcement through TFS is listed below. [Bans](docs/bans.md) |

### Game Bridge required

**Game Bridge** queues commands in the game database. A registered TFS Lua handler executes each command and
records the outcome for LAAC. The base transport uses SQL and Lua. Native operations also require the corresponding
C++ patches and a rebuilt TFS binary. The [installation matrix](integrations/tfs/README.md#features-that-require-a-working-game-bridge)
lists the exact prerequisites for each feature.

| Feature | Operations that require Game Bridge |
| --- | --- |
| **Live moderation** | Kick a character, teleport them to their temple, apply or release game login holds, and complete a required rename. The bridge ban backend applies, shortens or lifts bans and supports live relocation and kick. [Game-account bans](docs/bans.md) · [Character moderation](docs/admin.md#character-operation-journal) |
| **Guild management and notices** | Runtime guild creation and renaming, admission, leaving or removal, rank changes, leadership transfer, succession and dissolution. The runtime refresh extension updates connected players. In-game notices announce recruitment, lifecycle events and guild house sales. [Runtime](docs/guild-runtime.md) · [Membership](docs/guild-member-management.md) · [Leadership](docs/guild-leadership-and-deletion.md) · [Notices](docs/guild-activity-notifications.md) |
| **Guild war execution** | Apply agreed starts, peace or surrender in TFS and enforce frag limits and deadlines. Scoring also uses the TFS death hook. [War agreements](docs/guild-wars.md) · [Death hook](docs/guild-war-death-hook.md) |
| **House auctions, sales and rent** | In `read_write` mode, reserve bids in the bank, settle auctions and player resales, process rent, and charge optional fixed or per-square-meter listing fees. Guild house sales include leader submission and admin approval. The online seller receives an in-game listing notice. [Houses and fees](docs/houses.md#private-house-listing-fee) · [Engine operations](docs/engine-operations.md) · [Native house patches](integrations/tfs/patches/house-auctions/README.md) |
| **Native Item Shop delivery** | Deliver items and bundles, credit Premium Time, and grant outfits, addons or mounts when the engine advertises support. LAAC settles the order from the TFS receipt. [Delivery and recovery](docs/item-shop.md#delivery-and-recovery) |
| **Bridge diagnostics and monitoring** | Test a round trip, inspect the heartbeat and track command backlog and processing time. Authorized admins see charts from locally retained metric samples. [Communication](docs/game-bridge-communication.md) · [Monitoring](docs/game-bridge-monitoring.md) |

### Standalone shop plugin · Lua only

On **TFS 1.5 downgrade by Nekiro (8.60)**, the optional parcel GlobalEvent delivers one item type per order
(1–9 units, optional Action ID) to the selected town depot, including when the recipient is offline. This is a
separate Item Shop backend with its own queue and heartbeat. Bundles, Premium Time and cosmetic rewards use the
native delivery route above. [Installation, supported offers and recovery](integrations/tfs/standalone-parcel/README.md)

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
- `PDO` (Composer requirement `ext-pdo`) and the `pdo_mysql` driver for MariaDB connections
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

## License

LAAC is distributed under the [MIT License](LICENSE).
