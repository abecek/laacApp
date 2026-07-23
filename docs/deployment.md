# Deployment Notes

Production is assumed to run on Ubuntu with Nginx, PHP-FPM, Redis, and MariaDB. Production Docker is not assumed at this stage.

The CA and certificate under `.docker/local-tls/` belong exclusively to local development. They must not be copied to
a server or used as production TLS configuration. Production certificates should be provisioned by the deployment
platform or a public ACME provider, and production `APP_URL` and `SESSION_SECURE_COOKIE` must describe that HTTPS
origin.

Typical deployment commands:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

The queue worker should run under a process supervisor:

```bash
php artisan queue:work
```

The scheduler needs a single cron entry:

```cron
* * * * * cd /path/to/laacApp && php artisan schedule:run >> /dev/null 2>&1
```

Due scheduled content is normalized to the explicit `published` state every ten minutes by default. Configure it with
`CONTENT_PUBLISH_DUE_ENABLED`, `CONTENT_PUBLISH_DUE_SCHEDULE`, and `CONTENT_PUBLISH_DUE_BATCH_SIZE`. Public reads remain
time-aware, so a delayed scheduler does not delay visibility. The non-overlapping task writes transition, failure, and
batch-summary events to `storage/logs/content-operations.log`.

The sitemap task is enabled by default and runs nightly according to `CONTENT_SITEMAP_SCHEDULE` (`0 2 * * *` by
default). The scheduler user must be able to create temporary files in `public/` and atomically replace
`public/sitemap.xml`. Run an initial generation during deployment after migrations and required seeders:

```bash
php artisan seo:sitemap:generate
```

Set `CONTENT_SITEMAP_ENABLED=false` only when another deployment process owns sitemap publication. This removes the
scheduled task and the sitemap declaration from dynamic `robots.txt`, while preserving manual command access.

Media Library assets use explicitly recorded Laravel Filesystem disks. Deployments must make those disks durable across
releases and ensure each adapter can generate a public URL. The default local driver stores files below
`storage/app/public`, exposed through `public/storage`; object-storage deployments may point `CONTENT_MEDIA_DISK` at an
S3-compatible or custom public disk. Saved content contains an asset UUID instead of its storage path, so a relocation
process can copy originals/variants and update their disk/path metadata without rewriting content. Keep the old storage
available until that process has been verified, and do not enable physical cleanup during a migration.

Game database credentials should be configured through environment variables and may point to a separate MariaDB server.

## Public Locale Configuration

Public localization uses:

```dotenv
PUBLIC_LOCALES=en,pl,br
PUBLIC_DEFAULT_LOCALE=en
PUBLIC_FALLBACK_LOCALE=en
PUBLIC_LOCALE_COOKIE=laac_locale
PUBLIC_LOCALE_COOKIE_DAYS=365
```

The default and fallback locale must both appear in `PUBLIC_LOCALES`; invalid configuration fails during application
bootstrap instead of silently changing URL semantics. Changing the default locale changes which language owns
unprefixed public URLs, so deployments should review redirects, CDN/search caches, canonical links, and externally
published URLs before making that change. Rebuild both configuration and route caches after locale configuration or
route changes.
