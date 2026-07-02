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
docker compose build php-fpm
docker compose up -d
docker compose exec php-fpm composer install
docker compose exec php-fpm php artisan key:generate
docker compose exec php-fpm php artisan migrate
```

Open http://localhost:8080 after the containers are running.

## Xdebug and PhpStorm

Xdebug is installed but disabled by default through `XDEBUG_MODE=off`.

To enable step debugging for a single command:

```bash
docker compose run --rm -e XDEBUG_MODE=debug php-fpm php artisan about
```

To enable it for the running PHP-FPM container, set this in `.env` and recreate the container:

```dotenv
XDEBUG_MODE=debug
XDEBUG_CLIENT_HOST=host.docker.internal
XDEBUG_CLIENT_PORT=9003
PHP_IDE_CONFIG=serverName=laac.local
```

In PhpStorm, configure a PHP server named `laac.local` with path mapping from the project root to `/var/www/html`.

## Mailpit

Laravel sends local mail through Mailpit:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

View captured mail at http://localhost:8025.
