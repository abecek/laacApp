# LAAC Local Installation Prompt

Use this file as the task brief for an AI agent with shell access to a LAAC checkout. Set up a local development
installation, verify it, and report which capabilities are ready. Start with the portal and admin panel. Configure
TFS, Stripe, background processing, or demo content when the requested work needs them.

Read the repository's [AGENTS.md](../AGENTS.md) before executing commands. Use the current checkout's
[requirements](../README.md#requirements), [Compose file](../docker-compose.yml), [environment template](../.env.example),
and [command wrappers](../bin/README.md) to verify setup details. If a command fails, diagnose its first error
before moving on. Report what you verified and what needs the operator's input.

## 1. Identify the checkout and Docker environment

1. Work from the application repository root, which contains `artisan`, `composer.lock`, `package-lock.json`, and
   `docker-compose.yml`. Check `git status --short` and preserve local changes.
2. On Windows, run the Bash wrappers from WSL 2 with Docker Desktop integration enabled for that distribution.
   Keep the checkout in the WSL filesystem. On Linux, use Docker Engine and its Compose plugin.
   The [README requirements](../README.md#requirements) link to both installation guides.
3. From the same shell, run `docker context show`, `docker info`, and `docker compose version`. Use the intended local
   daemon. If the machine cannot reach it, diagnose the context, Docker Desktop, or socket access before running LAAC.
4. Check for an existing Compose project before starting another copy. The default stack publishes ports
   `80`, `443`, `33061`, `33062`, `6379`, `1025`, and `8025`. Vite uses `5173` when run with its service ports.
   Inspect conflicts before changing or stopping any service. For a second checkout, give the test project its
   own Compose project name, nonconflicting port bindings, and separate volumes. A project name alone leaves port
   bindings unchanged.
5. Check whether `.env` already exists. Preserve it and its keys when resuming an interrupted setup. Before commands
   that write state, confirm that Laravel's `app` connection, Redis, and any enabled mail or game integrations point
   at the intended local resources. Consider shell overrides and cached Laravel configuration. Inspect credential
   presence without printing values or dumping the effective configuration into the conversation.

The default development setup uses Nginx, PHP-FPM, Composer, Node/Vite, two MariaDB services, Redis, and Mailpit.
The `app` connection owns LAAC data. The `game` and `game_runtime` connections belong to the game integration.
The supplied local `game-db` service starts MariaDB. TFS and its game schema have their own installation.
A fresh `.env.example` selects `APP_ENV=local`, the local `app-db` service, `GAME_DB_TRANSPORT=direct`,
`GAME_DB_HOST=game-db`, `GAME_DRIVER=null`, and a disabled game bridge. Game-account provisioning defaults to enabled.
For portal-only registration, set `GAME_ACCOUNT_INTEGRATION_ENABLED=false`. For game registration,
[configure the TFS driver, explicit profile and runtime credentials](game-account-integration.md#enabling-the-integration).
For tasks that send commands to the game, [set up the TFS Game Bridge](#set-up-the-tfs-game-bridge).

## 2. Configure local HTTPS and start the services

Make `laac.test` resolve to `127.0.0.1` on the browser host. On Windows, the file is
`C:\Windows\System32\drivers\etc\hosts`. On Linux, use `/etc/hosts`. Add a single entry if it is missing.

```text
127.0.0.1 laac.test
```

Host edits and certificate trust may require an operator action. Follow the [local TLS guide](local-development.md#first-run).
Keep the development CA private and verify TLS with the generated CA during smoke tests. Containers resolve
`laac.test` through the Compose network alias.

From the application checkout, run:

```bash
bin/up --build
bin/compose ps --all
```

`bin/up` creates a missing `.env` from `.env.example`, builds the local certificate tooling, prepares the pinned
Stripe CLI image, and starts the active Compose services. A cold build may take several minutes while compiling
PHP extensions. Monitor it through completion. In a non-interactive WSL session, Windows CA trust stays pending
until the operator uses `bin/https trust` or follows the guide.

The HTTPS check inside `bin/up` reaches `/__laac/health`, a lightweight PHP-FPM endpoint. Verify Laravel and its
database separately in step 5. The Node service supplies a runner image. An exited idle Node container is expected
when no frontend command is running.

## 3. Bootstrap Laravel and build the frontend

Complete the following steps in order on a fresh checkout. When resuming interrupted work, inspect which steps
have already succeeded and continue from the first incomplete step. Use the repository wrappers so Composer and
Node run inside the project containers.

| Step | Command | Expected result |
| --- | --- | --- |
| Install locked PHP dependencies | `bin/composer install` | `vendor/autoload.php` exists. Composer runs package discovery, Filament asset setup, and LAAC version metadata generation. |
| Set the Laravel application key | `bin/artisan key:generate` | `APP_KEY` is populated in `.env`. Run this only when the key is empty. |
| Install the database schema | `bin/artisan migrate` | The current application migrations run against the intended local `app` database. Initial settings defaults are created by the settings migration. |
| Load the baseline data | `bin/artisan db:seed` | Admin roles and permissions, system agreements, SEO records, and the navigation regions exist. The local baseline also provides its test user. |
| Expose public storage | `bin/artisan storage:link` | `public/storage` points at the application's public storage disk. Keep an existing correct link. |
| Install locked frontend dependencies | `bin/npm ci` | npm installs the packages from `package-lock.json`, including the Vite toolchain. |
| Build frontend assets | `bin/build` | `public/build/manifest.json` and its assets exist for the public themes and the admin panel. |

Use the committed lockfiles. If dependency installation reports a conflict or a missing extension, resolve that
specific failure before continuing. A `bin/up` restart preserves the checkout, installed dependencies, and named
volumes. Keep existing application data and keys when retrying individual setup steps.

## 4. Enable the capabilities needed for the task

### Administration and local demo content

If admin access is needed and the installation has no admin identity, create one for the local operator:

```bash
bin/admin-user-create --nickname=LocalAdmin --email=local-admin@example.test
```

Use the hidden password prompt in a private interactive terminal. Arrange credential entry and first-login TOTP
enrollment with the operator. Keep authentication settings intact. The baseline seeder creates an admin identity
only when the corresponding `ADMIN_SEED_*` values are supplied. See [First Admin Seeder](admin.md#first-admin-seeder)
and [Admin Two-Factor Authentication](admin.md#admin-two-factor-authentication).

To populate News and Changelog for a UI task, run `bin/seed ContentDemoSeeder` on the intended local database.
Consult [Local Development](local-development.md#database-seeding-policy) for the other optional demo seeders.

### Encrypted settings and account recovery

To store Stripe, SMTP, or other managed secrets in **System Settings**, configure a dedicated `SETTINGS_ENCRYPTION_KEY`.
For an empty value, use `bin/artisan settings:key:generate` in a private terminal and place its output in the
local `.env`. The command prints new key material. Keep it out of tool transcripts and preserve an existing
key so saved overrides stay readable. See [Application Settings](settings.md).

If testing Recovery Key flows, use `bin/artisan accounts:recovery-key-secret:generate --key-id=local-v1` as documented
in [Recovery-key lookup secrets](deployment.md#recovery-key-lookup-secrets). That command writes to `.env` and
preserves an existing secret unless forced. Use `bin/clear` after a local environment change when stale Laravel or
Filament caches would otherwise hide the change.

### Set up the TFS Game Bridge

Use this procedure for features that send commands to TFS, such as game moderation, guild runtime actions,
house auctions, or Item Shop delivery. The local `game-db` container provides MariaDB. You also need a running
test TFS instance with its game schema and an installed bridge for a supported profile.
See [which features require the bridge and patches](../integrations/tfs/README.md#features-that-require-a-working-game-bridge)
and [how the bridge delivers commands](game-bridge-communication.md).

1. Confirm the test TFS binary, source schema and driver profile. Use an isolated TFS and database for write scenarios.
   A local LAAC instance can still point to a shared or live game through a direct connection or an SSH tunnel.
   Identify the effective destinations before applying SQL, changing bridge settings, or starting workers.
   Use [the TFS profile guide](../integrations/tfs/README.md) and [Game Database Transport](game-database-transport.md).
2. Prepare the required native patches for the features in scope. Apply the profile's complete bridge SQL sequence to
   the **TFS game database** and grant the documented permissions to the TFS engine user and LAAC runtime user.
   Laravel migrations install the LAAC database schema. For the shipped Nekiro 8.60 profile, follow
   [Prepare and install the SQL](../integrations/tfs/nekiro-1.5-8.6/README.md#1-prepare-and-install-the-sql)
   and the [native patch guide](../integrations/tfs/patches/README.md).
3. Copy the full profile Lua set into TFS. Set `server` and `profile` in `data/laac-bridge/bridge-settings.lua` to the
   values used by LAAC. Copy the entry script to `data/globalevents/scripts/laac_bridge.lua`, register it once in
   `data/globalevents/globalevents.xml`, then reload GlobalEvents or restart the test TFS process. Use
   [Install the Lua files](../integrations/tfs/nekiro-1.5-8.6/README.md#2-install-the-lua-files) and
   [Register the TFS GlobalEvent](../integrations/tfs/nekiro-1.5-8.6/README.md#register-the-tfs-globalevent).
4. Configure LAAC's read and runtime game connections, driver and profile. For this profile, set `GAME_DRIVER=tfs`,
   `GAME_DRIVER_PROFILE=nekiro-1.5-8.6`, and `GAME_SERVER_KEY` to match the Lua `server` value. Run the read-only
   diagnostics below. For connection details, follow [Game Account Integration](game-account-integration.md#enabling-the-integration).

   ```bash
   bin/artisan game:driver:status
   bin/artisan game:driver:schema-check
   bin/artisan game-db:connection-test
   ```

5. Set `GAME_BRIDGE_ENABLED=true` in the local `.env` or enable **Game bridge transport** in
   **System Settings → Integrations → Game bridge**. Check any existing database override if the effective setting
   differs from `.env`. Refresh caches after deployment configuration changes and start the local scheduler and queue
   worker using [Daily Development](local-development.md#daily-development).
   See [Enable LAAC](../integrations/tfs/nekiro-1.5-8.6/README.md#3-enable-laac).
6. As a super admin, open **System Status → Features → Game bridge** and click **Check bridge status**. Confirm that
   the heartbeat is fresh and the specific operation needed for the task appears in the capabilities. On the isolated
   setup, run **Run round-trip test** and verify that TFS acknowledges the ping. The ping verifies transport. Test the
   requested feature separately with disposable fixtures and follow the [bridge diagnostics guide](game-bridge-monitoring.md).

For a house or shop delivery test, follow the feature's native prerequisites and activation steps first.
For shop delivery, configure **Default delivery town ID** and use a test offer. Report driver/schema, heartbeat,
ping, and tested feature capabilities separately from portal readiness. See [Houses](houses.md) and
[Item Shop delivery](item-shop.md#delivery-and-recovery).

### Scheduler, queue, and mail

For workflows that dispatch mail, run scheduled work, reconcile payments, or deliver game orders, verify the
configured destinations first. For game delivery, complete the [Game Bridge setup](#set-up-the-tfs-game-bridge).
If the stack is already running, run `bin/background start`. To resume a stopped
stack and start both background services together, follow [Daily Development](local-development.md#daily-development).

```bash
bin/start --with-background
bin/background status
```

Both the scheduler and the queue worker should be running. The scheduler first runs at the next minute boundary.
Use a harmless local mail scenario to verify delivery in [Mailpit](http://localhost:8025) when mail is in scope.
Before recreating `php-fpm`, use `bin/background stop` on this project if its background services are active.
See [Background Services](../bin/README.md#background-services) for their lifecycle.

### Stripe Sandbox

Use the [Stripe Sandbox guide](stripe-point-payments.md#configure-a-sandbox). Enable the Item Shop, configure its
required default delivery town, set up Sandbox credentials and an available point pack, and start the local webhook
listener with `bin/stripe listen` in a private terminal. The pinned CLI forwards to LAAC through Docker and prints
a webhook signing secret for that listener. Enter it in the local admin panel. Keep the listener and background
services running for the test. The Stripe Checkout flow for buying points can be tested independently of
TFS delivery. An actual item order also requires the game integration.

## 5. Verify the setup

Run these checks after the baseline setup:

```bash
bin/compose ps --all
bin/https verify
bin/composer check-platform-reqs
bin/artisan about
bin/artisan migrate:status
test -f public/build/manifest.json
```

Confirm all application migrations show as applied. From a shell with curl, check Laravel and a rendered page using
the generated public CA certificate:

```bash
curl -fsS --max-time 15 --cacert .docker/local-tls/ca.crt https://laac.test/up
curl -fsS --max-time 15 --cacert .docker/local-tls/ca.crt -o /dev/null https://laac.test/
```

These requests use the shell's hostname resolution. If browser access is part of the task, open
[laac.test](https://laac.test/) and the [admin panel](https://laac.test/admin) from that browser and verify styles
and navigation. For a frontend change, use `bin/build` again after editing assets or run the Vite development server
with `bin/compose run --rm --service-ports node npm run dev`. See [Frontend](../bin/README.md#frontend).

Run a targeted test for the requested flow. For a basic portal smoke test, use:

```bash
bin/test tests/Feature/HomePageTest.php
```

PHPUnit's base configuration uses isolated SQLite connections. Verify that any additional integration tests and
manual scenarios use the intended test data and game endpoints. See [Code Quality](quality.md) and
[Functional Testing](functional-testing.md) when broader verification is in scope.

## 6. Diagnose common first-run failures

| Symptom | First check |
| --- | --- |
| Docker commands fail from WSL | Check Docker Desktop, integration for the active distribution, the Docker context, and socket access. |
| `bin/up` passes but Laravel fails to boot | Check `vendor/autoload.php`, `APP_KEY`, and the `app` database. The internal HTTPS check verifies PHP-FPM reachability. |
| Browser cannot resolve or trust `laac.test` | Check the browser host's hosts file and CA trust. Compare with `bin/https verify`, which runs inside Compose. |
| Migration cannot connect | Inspect `bin/compose ps` and `bin/logs app-db`. On first boot MariaDB initializes its volume. Retry after it becomes ready and confirm the target is local. |
| Missing Vite manifest or unstyled pages | Check the result of `bin/npm ci` and `bin/build`. Check for a stale `public/hot` file if a previous Vite server was interrupted. |
| Vite reports `EACCES` under `public/build` | Check ownership of the generated directory and the UID/GID used by the Node container. Repair the generated output's ownership before retrying. |
| `bin/background start` reports missing `pcntl` | Rebuild the local runtime with `bin/up --build`. The current PHP Dockerfile installs `pcntl`. |
| Admin menu entries are missing | Verify the baseline seeder ran, the admin has the proper role, and the feature is enabled. Investigate stale component caches after checking those conditions. |
| Game bridge heartbeat is missing, stale, or missing a capability | Check the TFS process and GlobalEvent registration, matching server/profile, installed SQL, Lua, database grants, and feature-specific patches. See [Set up the TFS Game Bridge](#set-up-the-tfs-game-bridge). |
| Point checkout succeeds but LAAC still shows a pending payment | Check the Sandbox listener, matching webhook signing secret, queue worker, and Stripe payment logs. Verify wallet credit behavior separately in the Sandbox settings. |

Check container logs with `bin/logs nginx`, `bin/logs php-fpm`, or the relevant service name. Exclude credentials
and personal data from logs shared outside the terminal. Use disposable fixtures for installation probes. Preserve
existing volumes, keys, and configuration unless the operator authorizes a reset.

## Completion report

Summarize which checkout and local environment you used, which setup commands succeeded, and which HTTP and database
checks passed. Report admin login, background workers, TFS, and Stripe only at the level you verified.
Identify any operator action still needed, such as hosts setup, CA trust, TOTP enrollment, or private credentials.
Leave secrets out of the report.
