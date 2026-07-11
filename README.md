# LAAC Account Maker

LAAC is a Laravel-based Wow / Open Tibia / Generic account maker and web portal. The project is built as a modular monolith with Laravel, Livewire, Filament, Tailwind CSS, MariaDB, Redis, and Mailpit planned as first-class parts of the stack.

Milestone 1 contains only the local foundation: Laravel, Docker, PHP-FPM, Nginx, two MariaDB services, Redis, Mailpit, Xdebug-ready PHP configuration, and code quality tools. Business modules such as accounts, characters, guilds, news, and the admin panel are intentionally not implemented yet.

The project currently uses Laravel 12.x on PHP 8.4. Laravel 13 was initially resolved by Composer, but its Symfony 8 dependency chain is not compatible with the required PHPMD/PDepend tooling yet. Laravel 12.x is the closest stable compatible baseline for this milestone.

## Local URLs

- Application: http://localhost:8080
- Mailpit UI: http://localhost:8025
- App database host port: `33061`
- Game database host port: `33062`

## Quick Start

```bash
cp .env.example .env
docker compose build php-fpm
docker compose up -d
docker compose exec php-fpm composer install
docker compose exec php-fpm php artisan key:generate
docker compose exec php-fpm php artisan migrate
```

## Quality Checks

```bash
docker compose exec php-fpm composer quality
```

## Content Demo Data

Public news and changelog pages can be populated locally with deterministic demo content:

```bash
docker compose exec php-fpm php artisan db:seed --class=ContentDemoSeeder
```

See [docs/content.md](docs/content.md) for the current read-only content system and local seeding notes.

See the `docs/` directory for local development, database connection, deployment, and quality notes.
