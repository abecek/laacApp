# Project Command Wrappers

The scripts in this directory are convenience wrappers for the local Docker environment. They resolve the project root from the script location, so they can be run from any working directory.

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
bin/npm install
bin/npm run dev
```

Run npm commands in the `node` container.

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

Prepare local HTTPS and start all services in detached mode. Missing `.env` and local certificates are created
automatically. On the first interactive WSL start, choose whether to trust the project CA for the current Windows user
or continue with browser warnings. A skipped choice is remembered locally. Non-interactive starts never modify the
Windows trust store. The wrapper finishes by checking `https://laac.test` through Docker's internal DNS.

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
bin/start
```

Start existing stopped project containers without recreating them.

```bash
bin/down
```

Stop and remove project containers and the project network. Docker volumes are preserved unless Docker Compose options are passed explicitly.

```bash
bin/stopall
```

Stop all project containers without removing them.

```bash
bin/restart
```

Restart all project containers.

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
