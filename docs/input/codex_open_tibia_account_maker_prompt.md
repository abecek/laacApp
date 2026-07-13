# Codex Master Prompt — Open Tibia Account Maker / Web Portal

You are working on a new Laravel-based web application for an Open Tibia server. 
The project is an Account Maker and web portal inspired by the functionality of MyAAC
(MyAAC code is present under `/home/mike/projects/laac/myaac` directory on wsl - do not copy the code),
but it must **not** copy MyAAC architecture or code.
Use MyAAC only as a functional reference, not as an implementation reference.

The application must be written using modern Laravel best practices, clean architecture principles, SOLID, PSR standards, readable code, modular structure, and future extensibility in mind.

The project owner is an experienced PHP developer with a Magento/Adobe Commerce background, so maintainability, explicit structure, modularity, and long-term extensibility are important.

---

## 1. High-level goal

Build a modern Open Tibia Account Maker / Web Portal using:

- Laravel
- Livewire
- Filament admin panel
- Tailwind CSS
- Alpine.js
- Vite
- PHP 8.4, if compatible with the selected Laravel version and packages
- MariaDB 10.6.x
- Nginx + PHP-FPM
- Redis
- Mailpit for local email catching
- Xdebug for PhpStorm

Before installing packages, verify compatibility between:

- latest stable Laravel version
- PHP 8.4
- Livewire
- Filament
- spatie/laravel-permission
- PHPStan/Larastan
- PHPMD
- Laravel Pint
- PHPUnit

If PHP 8.4 or the latest Laravel version causes package incompatibilities, explicitly report that and choose the closest stable compatible version. Do not silently downgrade without explanation.

---

## 2. Important project rule

Do not attempt to generate the entire project in one huge step.

Proceed incrementally:

1. Prepare local environment and base Laravel project.
2. Configure quality tools and project standards.
3. Configure Docker, Nginx, PHP-FPM, MariaDB, Redis, Mailpit, Xdebug.
4. Configure two database connections.
5. Create the base architecture and module structure.
6. Add authentication and account synchronization foundation.
7. Add theme system and public layout foundation.
8. Add Filament admin panel foundation and ACL.
9. Add logging architecture.
10. Add game database check/upgrade commands.
11. Add public modules and admin modules step by step.

At each stage:

- Explain what you are about to change.
- Modify only the files required for that stage.
- Keep the code clean, typed, and readable.
- Run or suggest relevant commands.
- Summarize what was changed.
- Ask for confirmation before implementing very large modules.

After each major milestone:

- Validate project documentation against the code that was actually delivered.
- Update affected Markdown files before treating the milestone as closed.
- Remove stale "future milestone" wording for features that have been implemented.
- Document newly introduced routes, commands, environment variables, permissions, activity events, scheduler entries,
  storage paths, and operational logs.

---

## 3. Local development environment

The target local environment is:

- Windows host
- WSL2 Ubuntu
- Docker Desktop
- Project stored in the WSL filesystem, for example `/home/mike/projects/laac/laacApp`, 
your base location is `/home/mike/projects/laac`
- Docker Compose based setup
- Nginx, not Apache

Do not use Vagrant.

The local environment should contain services similar to:

- `app` or `php-fpm` — PHP 8.4 / PHP-FPM application container
- `nginx` — web server
- `app-db` — MariaDB 10.6.x for Laravel application database
- `game-db` — MariaDB 10.6.x for local Open Tibia / TFS database copy
- `redis` — cache, queue, optional session storage
- `mailpit` — local SMTP/email catcher
- `node` or npm tooling through the app container — Vite/Tailwind build

The project must support Xdebug for PhpStorm. Document how to enable/disable Xdebug locally.

Use Nginx + PHP-FPM locally and assume Nginx + PHP-FPM for production deployment.

---

## 4. Production deployment assumptions

Do not containerize production at the beginning.

Production should be assumed as:

- Ubuntu server
- Nginx
- PHP-FPM
- Redis
- MariaDB connection to app database
- separate MariaDB connection to game database, possibly on another dedicated server
- deployment through Git/composer/npm/artisan commands

The project should include deployment notes for:

- `composer install --no-dev --optimize-autoloader`
- `php artisan migrate --force`
- `php artisan config:cache`
- `php artisan route:cache`
- `php artisan view:cache`
- `npm ci`
- `npm run build`
- queue worker setup
- Laravel Scheduler cron entry

Do not assume production Docker unless explicitly requested later.

---

## 5. Database architecture

The application must use two separate database connections:

1. `app` — Laravel application database.
2. `game` — Open Tibia / TFS game database.

The application database is responsible for:

- web users
- web authentication
- Laravel password hashes
- admin roles and permissions
- settings/configuration
- news/posts/changelog/content
- logs/audit records if stored in database
- theme settings
- application-specific metadata
- mapping between Laravel users and game accounts

The game database is responsible for:

- TFS accounts
- players
- guilds
- houses
- deaths/kills
- bans
- spells/creatures if stored there or imported there
- other TFS runtime data

The code must always refer to the game database using a configured connection name, for example `game`, and never hardcode database credentials.

The default local mode should use a local `game-db` container. The application must also support switching to a remote/staging game database through `.env` configuration.

---

## 6. Remote/staging game database access

The project must leave a safe option to connect local Laravel to a remote/staging TFS database.

Do not require direct public MariaDB exposure.

Preferred approach:

- local Laravel connects to `127.0.0.1:<local_port>`
- developer manually opens an SSH tunnel to the remote server

Provide an example script such as:

~~~bash
bin/open-game-db-tunnel.sh
~~~

Example concept:

~~~bash
ssh -L 3337:127.0.0.1:3306 ubuntu@remote-staging-server
~~~

Example `.env` values:

~~~dotenv
GAME_DB_CONNECTION=mysql
GAME_DB_HOST=127.0.0.1
GAME_DB_PORT=3337
GAME_DB_DATABASE=tfs15downgrade860
GAME_DB_USERNAME=tfs_user
GAME_DB_PASSWORD=secret
~~~

Add clear warnings that direct connection to a production game database should not be the default local development mode.

---

## 7. Known current TFS database context

The current dedicated server uses:

- Ubuntu 22.04
- MariaDB 10.6.22
- TFS database name: `tfs15downgrade860`

Current `accounts` table structure:

~~~sql
CREATE TABLE `accounts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(32) NOT NULL,
  `password` char(40) NOT NULL,
  `secret` char(16) DEFAULT NULL,
  `type` int(11) NOT NULL DEFAULT 1,
  `premium_ends_at` int(10) unsigned NOT NULL DEFAULT 0,
  `email` varchar(255) NOT NULL DEFAULT '',
  `creation` int(11) NOT NULL DEFAULT 0,
  `key` varchar(20) NOT NULL DEFAULT '0',
  `email_new` varchar(255) NOT NULL DEFAULT '',
  `email_new_time` int(11) NOT NULL DEFAULT 0,
  `rlname` varchar(255) NOT NULL DEFAULT '',
  `location` varchar(255) NOT NULL DEFAULT '',
  `page_access` int(11) NOT NULL DEFAULT 0,
  `email_code` varchar(255) NOT NULL DEFAULT '',
  `next_email` int(11) NOT NULL DEFAULT 0,
  `premium_points` int(11) NOT NULL DEFAULT 0,
  `create_date` int(11) NOT NULL DEFAULT 0,
  `create_ip` int(11) unsigned NOT NULL DEFAULT 0,
  `last_post` int(11) NOT NULL DEFAULT 0,
  `flag` varchar(80) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
~~~

The `password char(40)` field most likely indicates a SHA-1-like game password hash, but do not spread this assumption across the codebase. Implement a dedicated game password hashing service/adapter.

TFS database schema is present in file: `tfs15downgrade860_schema.sql`

---

## 8. Password and account model

Web authentication is authoritative in the Laravel application database.

Requirements:

- Store Laravel/web account passwords only in the Laravel app database using Laravel's secure password hashing mechanism.
- Never store plain text passwords.
- Never log passwords, password hashes, password reset tokens, email verification tokens, remember tokens, session IDs, API keys, database credentials, or other secrets.
- When a web user account is created, create the corresponding game account in the TFS `accounts` table.
- The TFS `accounts.password` value is only a synchronized game-compatible hash required by the game server.
- Use a dedicated service/interface for game password hashing, for example:
  - `GamePasswordHasherInterface`
  - `Sha1GamePasswordHasher`
- Do not put password hashing logic in controllers, Livewire components, Filament resources, Blade views, or Eloquent models.
- When the web password changes or is reset, update the Laravel password first, then synchronize the compatible game hash to the game database.
- Because application DB and game DB may be separate physical servers, avoid assuming reliable cross-database transactions. Use clear service-level error handling and synchronization status.

Create an application-side mapping between web users and game accounts, for example a table similar to:

- `game_account_links`

Possible fields:

- `id`
- `user_id`
- `game_account_id`
- `game_account_name`
- `sync_status`
- `last_synced_at`
- `created_at`
- `updated_at`

The exact schema may be adjusted if a better Laravel-style approach is justified.

---

## 9. Game database schema validation and upgrade system

Laravel migrations must manage only the Laravel app database.

Do not use normal Laravel migrations directly for arbitrary TFS/game database changes.

Implement a separate game database schema check/upgrade mechanism inspired conceptually by Magento `setup:upgrade`, but implemented in a Laravel-appropriate way.

Required Artisan commands:

- `php artisan game-db:check`
- `php artisan game-db:upgrade`
- `php artisan game-db:upgrade --dry-run`
- optionally `php artisan game-db:install`

Requirements:

- Validate required game database structure.
- Detect missing tables, columns, indexes, or incompatible definitions needed by this web application.
- Apply required safe patches when explicitly requested.
- Patches must be idempotent.
- Support dry-run mode.
- Log all checks and upgrades.
- Protect against accidentally running destructive operations on the wrong environment.
- Never silently alter game database schema in normal HTTP requests.
- Keep game database schema patches in a dedicated directory such as:
  - `database/game/schema/`
  - `database/game/patches/`
  - `database/game/seeds/`

---

## 10. Architecture

Use a modular monolith architecture.

Do not copy Magento modules 1:1, but keep a clear modular/domain-oriented structure.

Suggested structure:

~~~text
app/
├── Domain/
│   ├── Account/
│   ├── Character/
│   ├── Guild/
│   ├── House/
│   ├── News/
│   ├── Changelog/
│   ├── Server/
│   ├── Content/
│   ├── Theme/
│   └── Logging/
├── Application/
│   ├── Account/
│   ├── Character/
│   ├── Guild/
│   ├── House/
│   ├── News/
│   └── ...
├── Infrastructure/
│   ├── GameDatabase/
│   ├── Mail/
│   ├── Theme/
│   ├── Tfs/
│   └── Logging/
├── Livewire/
└── Filament/
~~~

Principles:

- Livewire is public UI only.
- Filament is admin UI only.
- Controllers should be thin.
- Livewire components should be thin.
- Filament resources/pages should be thin.
- Application services/actions implement use cases.
- Domain classes implement domain rules.
- Infrastructure classes implement external concerns such as game database access, mail, logging adapters, filesystem, and TFS-specific behavior.
- Eloquent models may contain relationships, casts, scopes, and simple accessors/mutators, but must not contain complex business workflows.
- Business logic must not be hidden in Blade views, Filament resources, Livewire components, or controllers.

---

## 11. Code style and readability requirements

Follow PSR standards and Laravel best practices.

Use clear, descriptive variable, method, class, property, and constant names.

Do not use cryptic or meaningless names such as:

- `$a`
- `$b`
- `$x`
- `$v`
- `$r`
- `$rd`
- `$d`
- `$tmp`
- `$data` when the meaning can be expressed more clearly

Allowed exception:

- `$e` may be used for caught exceptions.

Prefer names such as:

- `$accountData`
- `$gameAccount`
- `$playerEntity`
- `$guildMember`
- `$configurationValue`
- `$loggerContext`
- `$selectedTheme`
- `$characterName`
- `$gameDatabaseConnection`

Naming rules:

- Use `camelCase` for variables, properties, and methods.
- Use `PascalCase` for classes, interfaces, enums, DTOs, actions, services, and value objects.
- Use `UPPER_SNAKE_CASE` for constants.

Methods should have descriptive names, but avoid unnecessarily long or awkward names.

Prefer:

- `createGameAccount()`
- `synchronizeGamePassword()`
- `validateGameDatabaseSchema()`
- `resolveActiveTheme()`
- `buildLoggerContext()`

Avoid vague names:

- `handle()`
- `process()`
- `run()`

unless the class context makes the meaning obvious, for example an Artisan command, job, or single-purpose Action class.

All PHP methods should declare parameter types and return types whenever possible.

Use PHPDoc for:

- complex array shapes
- collections
- generic-like structures
- public services/actions where the intent is not obvious from native types
- properties that cannot be fully expressed through native PHP types

Good:

~~~php
public function createAccount(CreateAccountData $accountData): Account
~~~

Bad:

~~~php
public function create($data)
~~~

Additional rules:

- Use readonly properties where appropriate.
- Use constructor property promotion where it improves readability.
- Prefer dependency injection over facades in domain/application services.
- Prioritize maintainability and readability over cleverness or brevity.
- Do not write overly compact code.
- Do not hide important behavior in magic helpers when explicit services/actions would be clearer.
- All code comments must be written in English.
- All README and technical documentation files must be written in English.

---

## 12. Quality tools

Configure quality tooling from the beginning.

Required:

- Laravel Pint
- PHPStan or Larastan
- PHPMD
- PHPUnit available

Tests do not need to be written extensively in the first stage, but the project must be testable and PHPUnit must be available.

Add Composer scripts similar to:

~~~json
{
  "scripts": {
    "lint": "pint --test",
    "format": "pint",
    "analyse": "phpstan analyse",
    "mess": "phpmd app text phpmd.xml",
    "test": "phpunit",
    "quality": [
      "@lint",
      "@analyse",
      "@mess",
      "@test"
    ]
  }
}
~~~

Adjust commands if package versions require slightly different syntax.

---

## 13. Admin panel

Use Filament for the admin panel.

Important rule:

- Filament is only the admin UI layer.
- Application/domain logic must not depend on Filament.
- Filament resources/pages/actions must delegate to application services/actions.

The admin panel should be simple, useful, and intuitive. It does not need to match the fantasy/OTS public theme.

The admin panel must use ACL/roles/permissions.

Use a compatible version of `spatie/laravel-permission` unless a better compatible Laravel-native option is justified.

Initial roles may include:

- `super_admin`
- `admin`
- `game_master`
- `content_manager`
- `support`
- `moderator`

Example permissions:

- `accounts.view`
- `accounts.update`
- `accounts.delete`
- `players.view`
- `players.update`
- `players.delete`
- `guilds.view`
- `guilds.update`
- `guilds.delete`
- `houses.view`
- `houses.update`
- `news.view`
- `news.create`
- `news.update`
- `news.delete`
- `settings.view`
- `settings.update`
- `logs.view`
- `reports.view`
- `statistics.view`

Do not implement a simplistic `is_admin` solution.

---

## 14. Admin Configuration section

The admin panel must include a top-level `Configuration` section intended for current and future settings.

Initial subsections:

- General
- Logging
- Theme
- News
- Mail
- Game Database
- Security
- System

Secrets and infrastructure credentials must stay in `.env`, not in the database/admin panel.

Configuration values stored in the database should include non-secret application behavior settings, such as:

- active public theme
- default locale
- news/posts per page
- logging profile
- site title
- server display name
- selected homepage settings

Game Database configuration in admin should show status/check information, not credentials.

---

## 15. Logging architecture

Implement a dedicated logging architecture based on Laravel/Monolog.

Do not scatter direct `Log` facade calls across domain/application code.

The application must support configurable logging profiles managed from the Filament admin panel:

- `debug`
- `staging`
- `production`

Default profile:

- `staging`

Profile behavior:

- `debug`: log `debug` and above
- `staging`: log `info` and above
- `production`: log `warning` and above

This logging profile is separate from `APP_ENV` and must be stored in application settings. The setting should be cached safely.

Implement domain-specific loggers/channels, for example:

- `accounts.log`
- `players.log`
- `guilds.log`
- `game-db.log`
- `admin.log`
- `mail.log`
- `security.log`
- `scheduler.log`

Each domain logger must write to its own file in `storage/logs`.

Every log entry must include a standardized prefix:

~~~text
LOGGER_NAME[pid: <process_id>, correlationId: <correlation_id>, userId: <authenticated_user_id_if_available>, ...additional_identifiers]: <message>
~~~

Example:

~~~text
ACCOUNTS_LOGGER[pid: 12343, correlationId: 01JZK3M9K8VX3S6TNZ6Z8Q2M91, userId: 89932, accountId: 15, gameAccountId: 8]: Game account synchronized successfully.
~~~

Requirements:

- `pid` is always required and must be added automatically using the current OS process ID.
- `correlationId` is always required and must be generated automatically per HTTP request, CLI command run, scheduler execution, or queue job.
- `userId` must be added automatically when an authenticated web/admin user exists.
- Additional identifiers may be passed through log context, for example `accountId`, `gameAccountId`, `playerId`, `guildId`, `requestId` if needed, etc.
- Scalar identifier-like context values should be included in the prefix when appropriate.
- Remaining context may be logged as structured JSON.
- Logs must never contain plain passwords, password hashes, reset tokens, email verification tokens, session IDs, remember tokens, API keys, database credentials, or other secrets.
- Sensitive values must be masked before logging.
- Domain/application services should depend on dedicated logger abstractions, not directly on Filament, Livewire, controllers, or the raw `Log` facade.

---

## 16. Mail

Use Laravel Mail and Notifications.

Do not use PHPMailer directly unless there is a strong technical reason.

Local development must use Mailpit.

Mail is needed for:

- password reset
- account recovery
- email confirmation
- resend email verification
- admin/system test email in the future

Mail-related settings exposed in admin may include non-secret values such as:

- mail from name
- mail from address

SMTP credentials must stay in `.env`.

---

## 17. Queue and scheduler

The project must be ready for queues and scheduled tasks.

Use Redis for queues unless compatibility or local simplicity suggests another default.

Queue use cases:

- sending mail
- processing images
- refreshing server statistics
- syncing selected game data
- future payment/shop operations

Laravel Scheduler must be supported as the Laravel equivalent of Magento `crontab.xml`.

Scheduled command expressions should be configurable through application configuration or environment variables when
the timing is operationally relevant.

Cleanup, retention, synchronization, and other potentially large scheduled operations must process bounded batches and
expose safe batch-size configuration instead of processing an unbounded dataset in a single scheduler run.

Production documentation must include a single cron entry for:

~~~bash
php artisan schedule:run
~~~

Local Docker environment should allow manually running:

~~~bash
php artisan schedule:run
php artisan queue:work
~~~

---

## 18. Public theme system

Implement a public theme system.

Start with one theme:

- `main`

The architecture must be ready for future themes.

Future themes should be able to inherit/fallback from the main theme.

Suggested structure:

~~~text
resources/views/themes/main/
├── layouts/
│   └── app.blade.php
├── partials/
│   ├── header.blade.php
│   ├── sticky-topbar.blade.php
│   ├── left-sidebar.blade.php
│   ├── right-sidebar.blade.php
│   └── footer.blade.php
├── pages/
├── livewire/
└── components/
~~~

Future example:

~~~text
resources/views/themes/dark/
~~~

If a child theme does not provide a view, the resolver should fallback to the parent/main theme.

The active theme must eventually be configurable from the admin panel.

Do not hardcode one theme path everywhere.

---

## 19. Public layout concept

The public layout should be prepared for a classic Open Tibia fantasy website style.

Conceptual layout:

- large fantasy header with server logo/artwork
- sticky/floating top bar at the top of the screen
- top bar contains quick links and server info such as online player count
- left sidebar with grouped navigation sections
- center content area
- right sidebar with login/register/download/server status boxes
- footer

Important behavior:

- Header/topbar stays.
- Left sidebar stays.
- Right sidebar stays.
- Only the central content changes depending on route/page.
- Homepage central content displays latest news/posts.
- Other pages such as highscores, characters, guilds, houses, spells, creatures replace the central news content.

The project owner may provide concept images. Use them as visual inspiration for the public theme, but do not implement pixel-perfect layout in the first infrastructure stage unless explicitly requested.

---

## 20. Frontend stack

Use:

- Blade
- Livewire
- Tailwind CSS
- Alpine.js
- Vite

Vite should handle CSS/JS builds.

Do not introduce Vue or React unless explicitly requested later.

Livewire components should remain thin and delegate business actions to application services/actions.

---

## 21. Content, posts, news, changelog, gallery

The application must support formatted content and image uploads for news/posts/changelog entries.

Prefer one of:

- sanitized rich text
- Markdown

Do not render raw untrusted HTML without sanitization.

BBCode compatibility may be added later as an optional layer, but do not force old BBCode architecture if a modern Laravel-friendly approach is better.

News requirements:

- latest news on homepage
- configurable posts per page from admin configuration
- pagination
- newest posts first
- image upload support
- safe content rendering

Changelog requirements:

- editable from admin panel
- similar content editing experience as news

Other content pages required in MVP:

- gallery
- FAQ
- team

---

## 22. i18n

The application must be i18n-ready from the beginning.

Default application language:

- English

Prepare for at least:

- English
- Polish

Technical requirements:

- Code comments must be written in English.
- README and technical documentation must be written in English.
- Translation keys should be used instead of hardcoded public UI strings when practical.
- Admin UI may initially be English.

---

## 23. Public MVP features — phase 1 target

The phase 1 target is broad, but implementation must be incremental.

Public pages/features:

- news / latest news
- news archive if needed
- characters
- highscores
- guilds
- houses
- creatures / monsters
- spells
- online players
- last kills
- bans
- server info
- gallery
- FAQ
- team
- changelog / change-log
- custom 404 page

Account features:

- account create/register
- login
- logout
- account lost / password reset for unauthenticated user
- account recovery
- manage account for authenticated user
- change email
- change password
- change account info
- confirm email
- resend email verification

Character features for authenticated users:

- create character
- delete character
- change character comment
- change character name
- change character sex

Guild features:

- create guild
- show guild
- guild list
- guild info
- invite player
- accept invite
- delete invite
- kick player with proper guild permissions
- leave guild
- delete guild with proper guild permissions
- delete guild by admin

Do not implement forum in phase 1.

---

## 24. Admin MVP features — phase 1 target

Filament admin panel should eventually include:

- dashboard
- accounts
- players
- news
- settings/configuration
- logs
- mailer/mail diagnostics
- reports
- statistics
- visitors
- phpinfo, protected by explicit permission
- version/system info
- mass account
- mass teleport
- editable changelog

Implementation should be incremental.

Security note:

- `phpinfo` must never be public.
- `phpinfo` must require a high-level admin permission.
- Admin tools such as mass account and mass teleport must be strongly permission-protected and audited.

---

## 25. Shop / premium points future note

Do not implement shop, premium points, wallet, payments, orders, or item shop in phase 1.

However, the architecture should not block adding them in the near future.

Future domains may include:

- Shop
- Wallet
- Payments
- Orders
- PremiumPoints

Do not create unnecessary shop implementation now.

---

## 26. Security requirements

Use Laravel security best practices.

Requirements:

- CSRF protection for web forms.
- Input validation through Form Requests, DTO validation, or Livewire validation as appropriate.
- Authorization through policies/permissions.
- Rate limiting for login, password reset, registration, and other sensitive endpoints.
- Secure password handling.
- Safe file upload handling.
- MIME/type/extension validation for images.
- Safe filenames for uploads.
- Do not expose game database credentials in admin panel.
- Do not log secrets.
- Admin actions that affect game data must be audited.

---

## 27. Storage and uploads

The project must be ready for public file uploads such as news images and gallery images.

Use Laravel filesystem/storage conventions.

Requirements:

- use `storage/app/public` or another explicit disk
- document `php artisan storage:link`
- validate uploaded files
- limit file size
- allow only safe image MIME types
- generate safe filenames
- avoid trusting user-provided filenames

---

## 28. Documentation

Create and maintain documentation in English.

Required documentation files may include:

- `README.md`
- `docs/local-development.md`
- `docs/database-connections.md`
- `docs/game-db-upgrade.md`
- `docs/deployment.md`
- `docs/logging.md`
- `docs/theme-system.md`

Documentation should explain:

- Windows + WSL2 + Docker Desktop setup
- project location recommendation in WSL filesystem
- Docker Compose commands
- Xdebug configuration for PhpStorm
- Mailpit usage
- two database connections
- local game DB dump import
- optional SSH tunnel to remote/staging game DB
- Nginx + PHP-FPM deployment assumptions
- scheduler and queue worker setup

---

## 29. MyAAC functional reference

MyAAC can be used as a functional checklist only.

Do not copy its architecture or procedural implementation style.

If you inspect MyAAC, focus on what features exist, not how they are written.

Examples of relevant MyAAC-like functionality:

- account creation
- password recovery
- character management
- guild management
- highscores
- online players
- last kills
- bans
- houses
- spells
- creatures
- server information
- news
- gallery
- FAQ
- team page
- changelog
- admin panel
- accounts admin
- players admin
- news admin
- settings
- logs
- statistics
- visitors
- mass account
- mass teleport

Again: do not copy implementation patterns from MyAAC unless they are independently good Laravel practices.

---

## 30. First implementation task

Start by preparing the project foundation only.

Do not implement all features at once.

First stage should produce:

1. Laravel project setup.
2. Docker Compose environment with Nginx + PHP-FPM + app-db + game-db + Redis + Mailpit.
3. PHP 8.4 or closest compatible version after compatibility check.
4. Vite/Tailwind/Livewire baseline.
5. Filament installed or prepared after compatibility check.
6. spatie/laravel-permission installed or prepared after compatibility check.
7. Two DB connections: `app` and `game`.
8. `.env.example` documenting both databases and Mailpit.
9. Xdebug configuration notes for PhpStorm.
10. Quality tools: Pint, PHPStan/Larastan, PHPMD, PHPUnit.
11. Composer scripts for quality checks.
12. Basic modular folder structure.
13. Basic documentation in English.

After this first stage, stop and summarize what was created before proceeding to business modules.

If you dont know something or has doubts ask!
