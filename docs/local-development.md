# Local Development

The local environment is designed for Windows with WSL2, Docker Desktop, and the project stored inside the WSL filesystem.

## Services

- `nginx`: serves Laravel from `public/` on https://laac.test and redirects local HTTP traffic to HTTPS.
- `php-fpm`: PHP 8.4 FPM application container with Composer, Redis extension, and Xdebug installed.
- `app-db`: MariaDB 10.6 for Laravel application data.
- `game-db`: MariaDB 10.6 for the local TFS game database. For actions executed inside the running engine,
  [set up the Game Bridge](#game-bridge-for-local-tfs).
- `redis`: cache, queue, and session backend.
- `mailpit`: local SMTP catcher and email UI.
- `node`: frontend build tooling with HTTPS/WSS Vite development server support on `laac.test:5173`.
- `stripe-cli`: one-off tool for [local Stripe Sandbox webhooks](stripe-point-payments.md#forward-webhooks-to-local-development).

## First Run

For an AI-assisted setup, see the [Local Installation Prompt](local-installation-prompt.md).

Before the first start, add this entry to `C:\Windows\System32\drivers\etc\hosts` on Windows using an editor running
as Administrator. On Linux, add it to `/etc/hosts`.

```text
127.0.0.1 laac.test
```

The project intentionally prints this entry instead of changing the Windows hosts file. Docker containers resolve
`laac.test` through the Compose network alias and do not need their own hosts entries.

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

Once the homepage opens, follow [First admin login](../README.md#first-admin-login) to enter the dashboard.
Before testing player registration, [connect your TFS profile and runtime SQL user](game-account-integration.md#enabling-the-integration).
For a portal-only checkout, set `GAME_ACCOUNT_INTEGRATION_ENABLED=false` in `.env`.
The [local demo walkthrough](../README.md#optional-demo-data) shows how to populate the news feed and switch themes.

`bin/up` also pulls the pinned Stripe CLI image when it is missing. Run `bin/stripe listen` when testing Stripe payments.

Open https://laac.test after the containers are running. `bin/up` creates `.env` from `.env.example` when needed,
generates the local CA and `laac.test` certificate in the ignored `.docker/local-tls/` directory, and asks on the first
interactive WSL start whether that CA should be trusted in the Windows Current User certificate store. Choosing trust
may display a Windows security confirmation. Choosing to continue without trust is remembered locally and leaves the
normal browser certificate warning in place. Non-interactive starts never modify the Windows trust store. The CA
private key remains local and is neither committed nor mounted into application containers.

The process is idempotent: ordinary starts reuse the current CA and certificate. The leaf certificate is renewed when
it has less than 30 days remaining. A skipped trust decision can be changed later without regenerating certificates.
Diagnose or manage HTTPS with:

```bash
bin/https status
bin/https trust
bin/https verify
bin/https regenerate --force
```

Native Linux environments do not receive silent system trust-store changes. Import `.docker/local-tls/ca.crt` into
the current user's browser or OS trust store. The PHP and Node containers receive the local CA automatically without
disabling TLS verification. `bin/https regenerate --force` creates a new CA, so the old CA may need to be removed from
the host trust store manually. On Windows, open `certmgr.msc`, select `Trusted Root Certification Authorities` ->
`Certificates`, and remove the certificate named `LAAC Local Development CA` when the project CA is no longer needed.

If you explicitly want to discard disposable local data and rebuild a clean development database, use:

```bash
bin/artisan migrate:fresh
bin/artisan db:seed
```

This destroys application-database data. Run the manual demo seeders separately when wanted; `migrate:fresh --seed`
does not include them.

## Daily Development

After [First Run](#first-run), start Docker and open a Bash shell in the LAAC checkout. From there, choose the
start command for the work at hand:

- `bin/start` resumes the existing web stack. Use this for portal or admin work that does not need scheduled jobs.
- `bin/start --with-background` resumes the stack and starts the scheduler and queue worker. Use this for scheduled
  tasks, queued mail, Stripe reconciliation, or game delivery once you have confirmed the configured destinations.
  For a checkout connected to a shared TFS, follow the [handoff procedure](../bin/README.md#background-services)
  before starting another set of workers.
- `bin/start mailpit` resumes only Mailpit. Pass another service name to resume just that service.

During development, use `bin/restart --with-background` to restart the stack together with the scheduler and queue
worker. The command waits for active work to finish before restarting the stack, then starts both background services.

Check what is running:

```bash
bin/compose ps
bin/background status
```

Open the [portal](https://laac.test/), [admin panel](https://laac.test/admin), or [Mailpit](http://localhost:8025)
as needed. Use `bin/logs php-fpm` or `bin/logs nginx` if the site fails to load.

If the containers have been removed, use `bin/up` to create them again. Use `bin/up --build` when the Dockerfile
or image build configuration changes. After frontend changes, run `bin/build` or use the
[Vite development server](../bin/README.md#frontend) for hot reload. Run `bin/npm ci` when the frontend lockfile
changes and `bin/composer install` when the PHP lockfile changes.

At the end of the session, shut down the background services first so they can finish active work, then stop
the other containers. Compose retains the project's data volumes for the next session.

```bash
bin/background stop
bin/stopall
```

## Game Bridge for local TFS

The portal works with the default disabled bridge. Use the bridge when testing features that send commands to a
running TFS instance, such as character moderation, guild runtime actions, house auctions, or Item Shop delivery.
The Compose `game-db` service provides MariaDB. Install the game schema and run a test TFS separately.
See [which features require a working Game Bridge](../integrations/tfs/README.md#features-that-require-a-working-game-bridge)
and [how it delivers commands](game-bridge-communication.md).

1. Choose the supported profile for the test TFS instance and verify the configured destinations. Follow the
   [game database connection guide](game-database-transport.md).
2. Install the required native patches, profile SQL and Lua from the relevant [TFS installation guide](../integrations/tfs/README.md).
   For the shipped Nekiro 8.60 profile, the [profile README](../integrations/tfs/nekiro-1.5-8.6/README.md) includes
   the [manual GlobalEvent registration](../integrations/tfs/nekiro-1.5-8.6/README.md#register-the-tfs-globalevent).
3. Match LAAC's driver, profile and server key to the Lua configuration. Once the source installation is ready, set
   `GAME_BRIDGE_ENABLED=true` in `.env` or turn on **System Settings → Integrations → Game bridge → Game bridge transport**.
   Start the scheduler and queue worker as described under [Daily Development](#daily-development).
4. In **System Status → Features → Game bridge**, check the heartbeat and the capability required by your task.
   On the test setup, run **Run round-trip test** and confirm that TFS acknowledges the ping.

The [local installation prompt](local-installation-prompt.md#set-up-the-tfs-game-bridge) includes the setup sequence,
diagnostic commands, and completion checks.

## Local Database Snapshots

> **Development-only:** remove the command registration and its supporting implementation before preparing the
> production release. See the `TODO` next to `ManageDatabaseSnapshotsCommand` in `bootstrap/app.php`.

The PHP image includes the MariaDB client needed for logical development snapshots. After initially receiving this
feature, rebuild the local topology:

```bash
bin/up --build
```

Do not recreate only `php-fpm` when `GAME_DB_TRANSPORT=ssh_tunnel`: the `game-db-tunnel` sidecar shares its network
namespace and must be recreated with it. If this already happened, repair the local topology with
`bin/compose up -d game-db-tunnel` and verify it with `bin/artisan game-db:status`.

Choose the contents when creating the snapshot. The two options can be combined.

```bash
bin/artisan db:snapshot dump before-functional-tests
bin/artisan db:snapshot dump with-settings --with-config
bin/artisan db:snapshot dump with-game --with-game-db
bin/artisan db:snapshot list
```

Files are written with restrictive permissions below the Git-ignored `storage/database-snapshots/<name>/` directory.
The manifest records the snapshot name, creation time, environment, included filenames and whether the app dump
includes System Settings. Names accept letters, numbers, dots, underscores, and dashes and never overwrite an
existing snapshot.

By default, the app dump skips `application_setting_defaults` (including the catalog revision) and
`application_setting_overrides`. Restoring it preserves the destination's System Settings. For an empty destination,
run `bin/artisan migrate` before restoring so those tables and the default catalog exist. Use `--with-config` on
**dump** to capture and restore the stored settings, including encrypted overrides. To use those overrides, the
destination needs the matching `SETTINGS_ENCRYPTION_KEY`. Earlier full snapshots still restore the settings they contain.

Restore the application database alone or both files:

```bash
bin/artisan db:snapshot restore before-functional-tests
bin/artisan db:snapshot restore with-game --with-game-db
```

Restore asks for confirmation because it replaces current data. `--force` skips that prompt for controlled automation.
`--with-game-db` is rejected unless `APP_ENV=local`. The game database is restored first, but two independent database
servers cannot be restored atomically; keep both SQL files until the restored state has been verified. The configured
database accounts must have the permissions required by `mariadb-dump` and `mariadb` respectively.

Generate or refresh the local sitemap with:

```bash
bin/artisan seo:sitemap:generate
```

The generated `public/sitemap.xml` is runtime output and is ignored by Git. Laravel Scheduler regenerates it nightly
when `PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED=true`. Use [bin/background](../bin/README.md#background-services) to run the local
scheduler and queue worker, or `bin/artisan schedule:run` for a manual pass. A manual pass runs all tasks due at that
time with the configured game database permissions.

The storage link exposes CMS media kept on the `public` filesystem disk under `/storage`. Running the command again is
not required while the link exists. Media Library uploads are stored locally by default and can be managed under the
Filament Content group. To exercise retirement and legacy-orphan cleanup manually, enable
`MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED` and run `bin/artisan content:media:cleanup`.

## Database Seeding Policy

`DatabaseSeeder` is the canonical baseline manifest for every application environment. It must contain all
production-safe, idempotent seeders required for a functional installation. It currently provisions:

- admin permissions and the Super Admin role through `AdminUserSeeder` and its dependencies;
- an initial admin identity only when all `ADMIN_SEED_*` values are explicitly configured;
- the base Server Rules agreement;
- the stable system-page SEO registry;
- stable `topbar`, `sidebar`, and `footer` navigation regions without editor-managed items;
- the deterministic public test user only in `local` and `testing` environments.

When adding a new seeder, classify it before merging:

1. Add required reference/setup data to `DatabaseSeeder` and verify that repeated execution is safe.
2. Keep demo, fixture, and scenario data out of `DatabaseSeeder`; run it explicitly with `bin/seed`.
3. Protect demo seeders with an environment guard when their data must never reach production-like environments.
4. Add or update `DatabaseSeederTest` when the canonical baseline changes.

The intentionally manual demo seeders are currently `ContentDemoSeeder`, `AgreementVersionDemoSeeder`, and
`OptionalAgreementDemoSeeder`. For a fully populated local demo environment, run:

```bash
bin/seed ContentDemoSeeder,AgreementVersionDemoSeeder,OptionalAgreementDemoSeeder
```

## Xdebug and PhpStorm

Xdebug is installed but disabled by default through `XDEBUG_MODE=off`.

To enable step debugging for a single command:

```bash
XDEBUG_MODE=debug bin/artisan about
```

To enable it for the running PHP-FPM container, set this in `.env` and recreate the container:

```dotenv
XDEBUG_MODE=debug,develop
XDEBUG_CLIENT_HOST=host.docker.internal
XDEBUG_CLIENT_PORT=9003
PHP_IDE_CONFIG=serverName=laac.test
```

In PhpStorm, configure a PHP server named `laac.test` with path mapping from the project root to `/var/www/html`.

For convenience, the project also ships a small wrapper:

```bash
bin/xdebug on
bin/xdebug off
bin/xdebug status
```

Unlike `bin/restart`, the wrapper recreates `php-fpm`, which is required for Docker environment changes such as `XDEBUG_MODE`.

### Minimal PhpStorm Configuration

1. In `.env`, keep the Xdebug block minimal and consistent with Docker:

```dotenv
XDEBUG_CLIENT_HOST=host.docker.internal
XDEBUG_CLIENT_PORT=9003
XDEBUG_MODE=off
PHP_IDE_CONFIG=serverName=laac.test
```

2. Enable Xdebug only when needed:

```bash
bin/xdebug on
```

3. In PhpStorm, configure `Settings` -> `PHP`:
- add a Docker Compose CLI interpreter using the `php-fpm` service

4. In `Settings` -> `PHP` -> `Servers`, add one server:
- `Name`: `laac.test`
- `Host`: `laac.test`
- `Port`: `443`
- `Debugger`: `Xdebug`
- enable `Use path mappings`
- map the project root to `/var/www/html`

5. Start listening in PhpStorm:
- `Run` -> `Start Listening for PHP Debug Connections`

6. Put a breakpoint in application code and open the page in the browser with the JetBrains Xdebug browser extension enabled.
- in the browser extension settings, use IDE key `PHPSTORM`
- if you intentionally use a different IDE key in PhpStorm/Xdebug, set the same value in the extension

7. After debugging, turn Xdebug back off:

```bash
bin/xdebug off
```

## Mailpit

Laravel sends local mail through Mailpit:

```dotenv
INTEGRATIONS_EMAIL_DELIVERY_TRANSPORT=smtp
INTEGRATIONS_SMTP_HOST=mailpit
INTEGRATIONS_SMTP_PORT=1025
```

View captured mail at http://localhost:8025.
