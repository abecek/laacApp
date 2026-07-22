# Local Development

The local environment is designed for Windows with WSL2, Docker Desktop, and the project stored inside the WSL filesystem.

## Services

- `nginx`: serves Laravel from `public/` on http://localhost:8080.
- `php-fpm`: PHP 8.4 FPM application container with Composer, Redis extension, and Xdebug installed.
- `app-db`: MariaDB 10.6 for Laravel application data.
- `game-db`: MariaDB 10.6 for the local TFS game database.
- `redis`: cache, queue, and session backend.
- `mailpit`: local SMTP catcher and email UI.

## First Run

```bash
cp .env.example .env
bin/up --build
bin/composer install
bin/artisan key:generate
bin/artisan migrate
bin/artisan db:seed
bin/artisan storage:link
```

Open http://localhost:8080 after the containers are running.

Because Milestone 9.2 intentionally replaces the pre-production agreement schema without preserving disposable local
acceptance data, reset an existing development database with the project wrappers:

```bash
bin/artisan migrate:fresh
bin/artisan db:seed
```

This destroys application-database data. Run the manual demo seeders separately when wanted; `migrate:fresh --seed`
does not include them.

Generate or refresh the local sitemap with:

```bash
bin/artisan seo:sitemap:generate
```

The generated `public/sitemap.xml` is runtime output and is ignored by Git. Laravel Scheduler regenerates it nightly
when `CONTENT_SITEMAP_ENABLED=true`; use `bin/artisan schedule:run` to exercise due tasks locally.

The storage link exposes CMS media kept on the `public` filesystem disk under `/storage`. Running the command again is
not required while the link exists. Media Library uploads are stored locally by default and can be managed under the
Filament Content group. To exercise retirement and legacy-orphan cleanup manually, enable
`CONTENT_MEDIA_ORPHAN_CLEANUP_ENABLED` and run `bin/artisan content:media:cleanup`.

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
PHP_IDE_CONFIG=serverName=localhost
```

In PhpStorm, configure a PHP server named `localhost` with path mapping from the project root to `/var/www/html`.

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
PHP_IDE_CONFIG=serverName=localhost
```

2. Enable Xdebug only when needed:

```bash
bin/xdebug on
```

3. In PhpStorm, configure `Settings` -> `PHP`:
- add a Docker Compose CLI interpreter using the `php-fpm` service

4. In `Settings` -> `PHP` -> `Servers`, add one server:
- `Name`: `localhost`
- `Host`: `localhost`
- `Port`: `8080`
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
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

View captured mail at http://localhost:8025.
