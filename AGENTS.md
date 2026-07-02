# Project instructions

This repository contains a Laravel + Livewire + Filament Open Tibia Account Maker / Web Portal.

## Main principles

- Use Laravel best practices.
- Keep business logic out of Livewire components, Filament resources, controllers, Blade views, and Eloquent models.
- Livewire is the public UI layer.
- Filament is the admin UI layer only.
- Domain/application logic must live in dedicated actions, services, DTOs, value objects, policies, and infrastructure adapters.
- Do not copy code or architecture from MyAAC. MyAAC may be used only as a functional reference.

## Technical defaults

- Target PHP 8.4 if compatible with selected packages.
- Use Nginx + PHP-FPM, not Apache.
- Use MariaDB 10.6.x locally.
- Use two database connections:
  - `app` for Laravel application data
  - `game` for TFS/Open Tibia database data
- Use Redis for cache and queue.
- Use Mailpit locally.
- Use Laravel Mail/Notifications, not PHPMailer directly.
- Use Laravel Scheduler for future scheduled tasks.

## Code quality

- Follow PSR standards.
- Use Laravel Pint, PHPStan/Larastan, PHPMD, and PHPUnit.
- Do not use cryptic variable names.
- Use clear camelCase variable and method names.
- Code comments and technical documentation must be written in English.
