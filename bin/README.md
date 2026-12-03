# Project Command Wrappers

The scripts in this directory are convenience wrappers for the local Docker environment unless otherwise stated.
They resolve the project root from the script location, so they can be run from any working directory.

The WSL/project root is `laacApp`. The application root inside the PHP container is `/var/www/html`.

## Application Container

```bash
bin/bash
```

Open an interactive shell in the `php-fpm` container at `/var/www/html`.

```bash
bin/artisan migrate
bin/artisan about
```

Run Laravel Artisan commands inside `php-fpm`.

```bash
bin/artisan db:snapshot dump baseline
bin/artisan db:snapshot dump baseline-with-settings --with-config
bin/artisan db:snapshot dump baseline-with-game --with-game-db
bin/artisan db:snapshot list
bin/artisan db:snapshot restore baseline
bin/artisan db:snapshot restore baseline-with-game --with-game-db
```

Create or restore logical MariaDB snapshots under the ignored `storage/database-snapshots/` directory. Every snapshot
contains `app.sql`, an optional `game.sql`, and a non-secret manifest. Game-database access is accepted only when
`APP_ENV=local`. Restore is destructive and asks for confirmation; `--force` is intended for controlled automation.
The default app dump preserves the destination's System Settings on restore. Use `--with-config` when creating a
snapshot to include those settings. For a fresh destination, see [Local Database Snapshots](../docs/local-development.md#local-database-snapshots).
The PHP image includes the MariaDB client used by this command. After pulling that Dockerfile change, use
`bin/up --build`; recreating only `php-fpm` breaks the shared network namespace of an SSH tunnel sidecar until
`game-db-tunnel` is recreated too.

```bash
bin/clear
```

Clear Laravel and package bootstrap caches through `php artisan optimize:clear`.

```bash
bin/seed AgreementSeeder
bin/seed AgreementSeeder,OptionalAgreementDemoSeeder
```

Run one or more selected Laravel seeders inside `php-fpm`. Multiple seeder class names can be separated by commas.
Use `bin/artisan db:seed` for the canonical idempotent application baseline; demo seeders remain explicit. See
`docs/local-development.md` for the seeding policy and the checklist for registering future baseline seeders.

```bash
bin/composer install
bin/composer dump-autoload
```

Run Composer inside `php-fpm`.

```bash
bin/admin-user-create --nickname=RootAdmin --email=root-admin@example.com
```

Create an admin identity in the application database. Without `--role` the command creates a `super_admin`; without
`--password` it uses a hidden prompt. See `docs/admin.md` for the validation rules and role requirements.

## Background Services

```bash
bin/background status
bin/background start
bin/background stop
```

Start the local stack with `bin/up --build` before first use. The background services share its PHP image and network
namespace, including access to the SSH database tunnel when configured. Standard `bin/up` starts the web stack.
`bin/background start` starts both background services, with the first scheduler pass at the next minute boundary.
`stop` waits for active scheduler passes and the queue worker's current job to finish. Pending queue jobs stay queued
for the next start. Use `bin/background stop` before stopping or recreating `php-fpm` to let active work finish.

On a native server with the [systemd units installed](../docs/deployment.md#switchable-background-services), use
`bin/background --native status`, `sudo bin/background --native start`, and `sudo bin/background --native stop`.

When two LAAC installations share a live TFS, finish `stop` on the current installation before running `start` on
the other. Manually run Artisan commands, HTTP actions and commands already submitted to TFS can still affect the
game. Review unresolved bridge operations as part of the handoff.

## Quality

```bash
bin/quality
```

Run the full Composer quality pipeline.

```bash
bin/format
```

Run the project formatter.

```bash
bin/test
bin/test --filter=PublicUserRegistrationActionTest
```

Run Laravel tests inside `php-fpm`.

## Frontend

```bash
bin/npm ci
bin/compose run --rm --service-ports node npm run dev
```

`bin/npm` runs one-off npm commands in the `node` container. Start the Vite development server with
`--service-ports` so the host browser can reach `https://laac.test:5173`.

```bash
bin/build
```

Run the frontend production build with `npm run build`.

## Docker Compose

```bash
bin/compose ps
bin/compose config
```

Run Docker Compose with the profile selected by `GAME_DB_TRANSPORT`. Direct mode enables the local `game-db`; SSH mode
enables the persistent tunnel sidecar without sourcing or executing `.env`.

```bash
bin/up
```

Prepare local HTTPS and start the standard services in detached mode. Missing `.env` and local certificates are created
automatically. On the first interactive WSL start, choose whether to trust the project CA for the current Windows user
or continue with browser warnings. A skipped choice is remembered locally. Non-interactive starts never modify the
Windows trust store. The wrapper finishes by checking `https://laac.test` through Docker's internal DNS.

```bash
bin/start
bin/start --with-background
bin/start mailpit
```

Start existing stopped project containers in the active profiles. Use `--with-background` on its own to resume the
stack, then start the scheduler and queue worker through `bin/background start`. A service name starts only that
container. See [Daily Development](../docs/local-development.md#daily-development) for when to use each command.

```bash
bin/stop mailpit
bin/stop game-db-tunnel
```

Stop selected project containers without removing them. At least one service name is required, so an accidental
argument-less call cannot stop the whole stack. Local functional scenarios use this to simulate one unavailable
dependency; see `docs/functional-testing.md`.

```bash
bin/stopall
```

Stop every project container without removing them. The wrapper accepts no arguments and rejects them explicitly; use
`bin/stop` for individual services.

```bash
bin/restart
bin/restart --with-background
bin/restart php-fpm
```

Restart project containers in the active profiles. A service name restarts only that container.
Use `bin/restart --with-background` on its own to let the scheduler and queue worker finish active work,
restart the stack, then start both background services even if they were previously stopped.

```bash
bin/down
```

Stop and remove project containers and the project network. Docker volumes are preserved unless Docker Compose options
are passed explicitly.

```bash
bin/https status
bin/https trust
bin/https verify
bin/https regenerate --force
```

Inspect the local certificate, install the previously skipped CA into the Windows Current User trust store, verify the
running HTTPS endpoint, or explicitly replace the project CA and leaf certificate. Normal starts use
`bin/https ensure` internally and retain the current CA. Regeneration may require removing the previous LAAC CA from
the Windows certificate store.

## Game Database Diagnostics

```bash
bin/artisan game-db:ssh-test
bin/artisan game-db:connection-test
bin/artisan game-db:status
```

Test the persistent SSH forward, database authentication plus `SELECT 1`, or both relevant layers. Outputs are
sanitized and never print hosts, usernames, passwords, secret-file paths, DSNs, or raw driver exceptions. See
`docs/game-database-transport.md` for configuration.

```bash
bin/game-db-ssh-authorized-key PUBLIC_KEY_FILE DATABASE_HOST DATABASE_PORT
```

Render the server-side `authorized_keys` entry for a dedicated LAAC tunnel identity. The output permits port forwarding
only to the literal database endpoint and leaves all other restrictions enabled.

```bash
bin/open-game-db-tunnel.sh
```

Open a foreground SSH forward for development and operator troubleshooting. It verifies `known_hosts` strictly but lets
OpenSSH prompt for a private-key passphrase, so it is not the persistent production supervisor. The normal Docker
topology uses the `game-db-tunnel` sidecar instead; see `docs/game-database-transport.md`.

```bash
bin/xdebug status
bin/xdebug on
bin/xdebug off
```

Toggle `XDEBUG_MODE` inside the local `.env` and recreate `php-fpm` so Xdebug environment changes actually apply.

```bash
bin/logs
bin/logs php-fpm
bin/logs -f nginx
```

Show Docker Compose logs. Arguments are passed directly to `docker compose logs`.

## Copying Files

```bash
bin/copytocontainer
```

Copy the whole local project root into `php-fpm:/var/www/html`.

```bash
bin/copytocontainer app/Models/User.php resources/views
```

Copy selected local files or directories into the same relative paths inside the application container.

```bash
bin/copyfromcontainer
```

Copy the whole application root from `php-fpm:/var/www/html` back into the local project root.

```bash
bin/copyfromcontainer app/Models/User.php storage/logs
```

Copy selected files or directories from the application container into the same relative paths locally.

The project is normally bind-mounted into the PHP container, so copy wrappers are mostly useful for manual sync/debug workflows or future non-mounted environments.
